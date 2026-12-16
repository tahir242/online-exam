<?php

namespace App\Services\Monitoring;

use App\Models\AnswerEvaluation;
use App\Models\AttemptActivityEvent;
use App\Models\AttemptQuestion;
use App\Models\CameraSnapshot;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamIncident;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ExamRuleException;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Live examination snapshot. Built with a handful of aggregate queries and cached for a few
 * seconds, so any number of open monitoring screens costs the database at most one build per
 * exam per interval. Presence comes from the cache heartbeat, not from database writes.
 */
class MonitoringService
{
    public const SNAPSHOT_TTL = 5;

    public function __construct(private ExamDeliveryService $delivery, private SettingsService $settings, private AuditLogger $audit) {}

    public function snapshot(Exam $exam): array
    {
        return Cache::remember('monitor.exam.'.$exam->id, self::SNAPSHOT_TTL, fn () => $this->build($exam));
    }

    public function forget(Exam $exam): void
    {
        Cache::forget('monitor.exam.'.$exam->id);
    }

    private function build(Exam $exam): array
    {
        $heartbeat = (int) $this->settings->get('exam.heartbeat_seconds', 30);
        $idleAfter = max(60, $heartbeat * 3);
        $now = now()->getTimestamp();

        $regs = DB::table('exam_registrations as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('student_profiles as sp', 'sp.user_id', '=', 'r.user_id')
            ->leftJoin('exam_rooms as rm', 'rm.id', '=', 'r.exam_room_id')
            ->where('r.exam_id', $exam->id)->where('r.status', 'approved')
            ->get(['r.user_id', 'u.name', 'u.username', 'u.avatar_path', 'sp.registration_no', 'r.seat_no', 'r.exam_room_id', 'rm.name as room']);

        $attempts = ExamAttempt::where('exam_id', $exam->id)
            ->get(['id', 'user_id', 'attempt_no', 'status', 'started_at', 'deadline_at', 'submitted_at', 'submit_reason', 'violation_count', 'flagged', 'question_count', 'answered_count', 'ip_address'])
            ->sortBy('attempt_no')->keyBy('user_id');

        $live = $attempts->where('status', 'in_progress')->pluck('id');
        $answered = $live->isEmpty() ? collect() : DB::table('attempt_questions')->whereIn('exam_attempt_id', $live)
            ->where(fn ($q) => $q->whereNotNull('selected_option_ids')->orWhereNotNull('answer_text'))
            ->groupBy('exam_attempt_id')->selectRaw('exam_attempt_id, COUNT(*) n')->pluck('n', 'exam_attempt_id');
        $seen = $live->isEmpty() ? [] : Cache::many($live->map(fn ($id) => 'attempt.seen.'.$id)->all());
        // Latest camera event per live attempt, for examinations with camera monitoring.
        $camera = $exam->camera_monitoring && $live->isNotEmpty() ? AttemptActivityEvent::whereIn('id', AttemptActivityEvent::whereIn('exam_attempt_id', $live)
            ->whereIn('type', array_diff(AttemptActivityEvent::CAMERA_TYPES, ['camera_object']))->groupBy('exam_attempt_id')->selectRaw('MAX(id)'))
            ->pluck('type', 'exam_attempt_id') : collect();

        // Evidence photos still waiting for an invigilator's decision, per attempt (any attempt state).
        $photos = $exam->camera_evidence ? CameraSnapshot::where('exam_id', $exam->id)->where('review', 'pending')->whereNotNull('path')
            ->groupBy('exam_attempt_id')->selectRaw('exam_attempt_id, COUNT(*) n')->pluck('n', 'exam_attempt_id') : collect();

        $rows = [];
        $counts = ['registered' => $regs->count(), 'not_started' => 0, 'writing' => 0, 'idle' => 0, 'submitted' => 0, 'flagged' => 0, 'violations' => 0, 'photos' => 0];
        foreach ($regs as $r) {
            $a = $attempts[$r->user_id] ?? null;
            $row = ['user_id' => $r->user_id, 'name' => $r->name, 'username' => $r->username, 'ref' => $r->registration_no, 'photo' => (bool) $r->avatar_path,
                'seat' => $r->seat_no, 'room_id' => $r->exam_room_id, 'room' => $r->room, 'attempt_id' => $a?->id, 'state' => 'not_started',
                'answered' => 0, 'questions' => 0, 'remaining' => null, 'last_seen' => null, 'violations' => 0, 'flagged' => false,
                'started' => $a?->started_at?->getTimestamp(), 'ip' => $a?->ip_address, 'reason' => $a?->submit_reason, 'camera' => null, 'photos' => (int) ($a ? ($photos[$a->id] ?? 0) : 0)];
            if ($a) {
                $row['questions'] = (int) $a->question_count;
                $row['violations'] = (int) $a->violation_count;
                $row['flagged'] = (bool) $a->flagged;
                if ($a->status === 'in_progress') {
                    $last = $seen['attempt.seen.'.$a->id] ?? null;
                    $row['last_seen'] = $last ? $now - $last : null;
                    $row['answered'] = (int) ($answered[$a->id] ?? 0);
                    $row['remaining'] = max(0, $a->deadline_at->getTimestamp() - $now);
                    $row['state'] = $last && ($now - $last) <= $idleAfter ? 'writing' : 'idle';
                    // Shown only while the candidate is connected; with no signal the camera state is unknown.
                    if ($exam->camera_monitoring && $row['state'] === 'writing') {
                        $row['camera'] = match ($camera[$a->id] ?? null) {
                            'camera_on', 'camera_restored' => 'ok',
                            'camera_no_face' => 'no_face',
                            'camera_looking_away' => 'looking_away',
                            'camera_multiple_faces' => 'multiple_faces',
                            default => 'off',
                        };
                    }
                } else {
                    $row['answered'] = (int) $a->answered_count;
                    $row['state'] = $a->status;
                }
            }
            match ($row['state']) {
                'not_started' => $counts['not_started']++,
                'writing' => $counts['writing']++,
                'idle' => $counts['idle']++,
                default => $counts['submitted']++,
            };
            $counts['flagged'] += $row['flagged'] ? 1 : 0;
            $counts['violations'] += $row['violations'];
            $counts['photos'] += $row['photos'];
            $rows[] = $row;
        }

        return ['rows' => $rows, 'counts' => $counts, 'built_at' => $now, 'idle_after' => $idleAfter];
    }

    /** Recent activity events (violations, starts, submissions) for an exam. */
    public function recentEvents(Exam $exam, int $limit = 30)
    {
        return AttemptActivityEvent::with('user:id,name,username')->where('exam_id', $exam->id)
            ->whereIn('type', array_merge(AttemptActivityEvent::VIOLATION_TYPES, AttemptActivityEvent::CAMERA_ALERTS, ['started', 'submitted', 'resumed', 'time_extended', 'terminated', 'reopened']))
            ->latest('id')->take($limit)->get();
    }

    public function terminate(ExamAttempt $attempt, User $by, string $reason): void
    {
        if (! $attempt->isInProgress()) {
            throw new ExamRuleException('This attempt is no longer in progress.');
        }
        DB::transaction(function () use ($attempt, $by, $reason) {
            ExamIncident::create(['exam_id' => $attempt->exam_id, 'exam_attempt_id' => $attempt->id, 'student_id' => $attempt->user_id,
                'reported_by' => $by->id, 'severity' => 'high', 'category' => 'termination', 'description' => $reason, 'action_taken' => 'terminated']);
            $this->delivery->submit($attempt, 'invigilator');
            $this->delivery->logEvent($attempt, 'terminated', ['by' => $by->id]);
        });
        $this->audit->log('attempt.terminated', $attempt, [], ['user_id' => $attempt->user_id], $reason, $by->id);
        $this->forget($attempt->exam);
    }

    /**
     * Why a submitted attempt cannot be reopened, or null when it can: only attempts the candidate
     * submitted or that were submitted automatically, before any examiner marking or result review.
     */
    public function reopenBlocker(ExamAttempt $attempt): ?string
    {
        if (! in_array($attempt->status, ['submitted', 'auto_submitted'], true)) {
            return $attempt->status === 'terminated' ? 'An attempt ended by an invigilator cannot be reopened.' : 'Only a submitted attempt can be reopened.';
        }
        if (! in_array($attempt->result_status, ['pending', 'evaluating', 'under_review'], true)) {
            return 'The result of this attempt has already been reviewed.';
        }
        $marked = AnswerEvaluation::where('stage', '!=', 'recalculation')
            ->whereIn('attempt_question_id', AttemptQuestion::where('exam_attempt_id', $attempt->id)->select('id'))->exists();

        return $marked ? 'An examiner has already marked answers of this attempt.' : null;
    }

    /**
     * Let the candidate continue a submitted attempt (for example one submitted by mistake). Saved answers
     * are kept; automatic marks and the result summary are cleared, so the next submission is scored afresh.
     * Activity and camera alert counts are kept. When the time is over, $minutes must give the candidate time.
     */
    public function reopen(ExamAttempt $attempt, User $by, int $minutes, string $reason): void
    {
        if ($blocker = $this->reopenBlocker($attempt)) {
            throw new ExamRuleException($blocker);
        }
        DB::transaction(function () use ($attempt, $by, $minutes, $reason) {
            // Checked again under the attempt lock: marking (ResultService::mark) takes the same lock, so a
            // mark saved while this request waited is visible here and blocks the reopening.
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            if ($blocker = $this->reopenBlocker($locked)) {
                throw new ExamRuleException($blocker);
            }
            $deadline = $minutes > 0 ? $locked->deadline_at->copy()->max(now())->addMinutes($minutes) : $locked->deadline_at;
            if ($deadline->lte(now()->addMinute())) {
                throw new ExamRuleException('The time of this attempt is over. Give the candidate some minutes to continue.');
            }
            $old = ['status' => $locked->status, 'submit_reason' => $locked->submit_reason, 'deadline_at' => $locked->deadline_at->toIso8601String()];
            $locked->forceFill([
                'status' => 'in_progress', 'submitted_at' => null, 'submit_reason' => null, 'deadline_at' => $deadline,
                'score' => null, 'max_score' => null, 'percentage' => null, 'correct_count' => null, 'incorrect_count' => null,
                'unanswered_count' => null, 'pending_evaluation_count' => 0, 'passed' => null, 'result_status' => 'pending', 'evaluated_at' => null,
            ])->save();
            AttemptQuestion::where('exam_attempt_id', $locked->id)->whereNull('evaluated_by')
                ->update(['is_correct' => null, 'awarded_marks' => null, 'evaluated_at' => null]);
            ExamIncident::create(['exam_id' => $locked->exam_id, 'exam_attempt_id' => $locked->id, 'student_id' => $locked->user_id,
                'reported_by' => $by->id, 'severity' => 'low', 'category' => 'reopened',
                'description' => ($minutes > 0 ? "+{$minutes} min: " : '').$reason, 'action_taken' => 'reopened']);
            $this->delivery->logEvent($locked, 'reopened', array_filter(['by' => $by->id, 'minutes' => $minutes ?: null]));
            $this->audit->log('attempt.reopened', $locked, $old, ['status' => 'in_progress', 'deadline_at' => $deadline->toIso8601String()], $reason, $by->id);
        });
        $this->forget($attempt->exam);
    }

    public function extend(ExamAttempt $attempt, User $by, int $minutes, string $reason): void
    {
        if (! $attempt->isInProgress()) {
            throw new ExamRuleException('Time can only be added to an attempt that is in progress.');
        }
        DB::transaction(function () use ($attempt, $by, $minutes, $reason) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            $old = $locked->deadline_at;
            $locked->forceFill(['deadline_at' => $old->copy()->max(now())->addMinutes($minutes)])->save();
            ExamIncident::create(['exam_id' => $attempt->exam_id, 'exam_attempt_id' => $attempt->id, 'student_id' => $attempt->user_id,
                'reported_by' => $by->id, 'severity' => 'low', 'category' => 'extra_time', 'description' => "+{$minutes} min: {$reason}", 'action_taken' => 'extra_time']);
            $this->delivery->logEvent($locked, 'time_extended', ['minutes' => $minutes, 'by' => $by->id]);
            $this->audit->log('attempt.time_extended', $locked, ['deadline_at' => $old->toIso8601String()], ['deadline_at' => $locked->deadline_at->toIso8601String()], $reason, $by->id);
        });
        $this->forget($attempt->exam);
    }
}
