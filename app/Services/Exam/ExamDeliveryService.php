<?php

namespace App\Services\Exam;

use App\Jobs\EvaluateAttemptJob;
use App\Models\AttemptActivityEvent;
use App\Models\AttemptQuestion;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamRegistration;
use App\Models\Paper;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\RichText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Server-authoritative examination delivery.
 *
 * All timing and eligibility decisions are made here using server time; the browser only
 * displays what the server returns. Answer keys are never included in any payload.
 */
class ExamDeliveryService
{
    /** Seconds of network grace accepted after the deadline for in-flight autosaves. */
    public const SAVE_GRACE_SECONDS = 10;

    public function registrationFor(User $user, Exam $exam): ?ExamRegistration
    {
        return ExamRegistration::where('exam_id', $exam->id)->where('user_id', $user->id)->first();
    }

    /**
     * @return array{ok: bool, reason: ?string, attempt: ?ExamAttempt, registration: ?ExamRegistration}
     */
    public function eligibility(User $user, Exam $exam): array
    {
        $registration = $this->registrationFor($user, $exam);
        $active = ExamAttempt::where('exam_id', $exam->id)->where('user_id', $user->id)->where('status', 'in_progress')->first();
        $fail = fn (string $reason) => ['ok' => false, 'reason' => $reason, 'attempt' => $active, 'registration' => $registration];

        if (! $user->is_active) {
            return $fail('Your account is not active.');
        }
        if (! $registration || $registration->status === 'cancelled') {
            return $fail('You are not registered for this examination.');
        }
        if ($registration->status !== 'approved') {
            return $fail('Your registration is awaiting approval.');
        }
        if ($exam->status !== 'scheduled') {
            return $fail($exam->status === 'cancelled' ? 'This examination has been cancelled.' : 'This examination is not open.');
        }
        if ($active) {
            if ($active->deadline_at->isPast()) {
                return $fail('Your time for this examination has ended.');
            }

            return ['ok' => true, 'reason' => null, 'attempt' => $active, 'registration' => $registration];
        }
        $now = now();
        if ($now->lt($exam->starts_at)) {
            return $fail('The examination has not started yet.');
        }
        // Checked before the window, so a candidate who sat the examination is told so, not that it has closed.
        $used = ExamAttempt::where('exam_id', $exam->id)->where('user_id', $user->id)->count();
        if ($used >= max(1, (int) $exam->max_attempts)) {
            return $fail('You have already submitted this examination.');
        }
        if ($now->gte($exam->ends_at)) {
            return $fail($used ? 'The examination window has closed.' : 'The examination window has closed. You did not sit this examination.');
        }
        if (! $exam->paper || $exam->paper->status !== Paper::STATUS_APPROVED) {
            return $fail('The examination paper is not available. Please inform the invigilator.');
        }

        return ['ok' => true, 'reason' => null, 'attempt' => null, 'registration' => $registration];
    }

    /**
     * Start (or resume) an attempt. Concurrency-safe: the registration row is locked so double
     * clicks or parallel requests cannot create two attempts.
     */
    public function start(User $user, Exam $exam, ?string $ip = null, ?string $userAgent = null): ExamAttempt
    {
        return DB::transaction(function () use ($user, $exam, $ip, $userAgent) {
            ExamRegistration::where('exam_id', $exam->id)->where('user_id', $user->id)->lockForUpdate()->first();

            $check = $this->eligibility($user, $exam);
            if (! $check['ok']) {
                throw new ExamRuleException($check['reason']);
            }
            if ($check['attempt']) {
                $this->logEvent($check['attempt'], 'resumed', ['ip' => $ip]);

                return $check['attempt'];
            }

            $now = now();
            $deadline = $exam->timing_mode === 'per_candidate'
                ? $now->copy()->addMinutes($exam->duration_minutes)->min($exam->ends_at)
                : $exam->ends_at->copy();

            $attemptNo = ExamAttempt::where('exam_id', $exam->id)->where('user_id', $user->id)->max('attempt_no') + 1;
            $attempt = ExamAttempt::create([
                'exam_id' => $exam->id, 'exam_registration_id' => $check['registration']->id, 'user_id' => $user->id,
                'attempt_no' => $attemptNo, 'status' => 'in_progress', 'started_at' => $now, 'deadline_at' => $deadline,
                'last_seen_at' => $now, 'ip_address' => $ip, 'user_agent' => mb_substr((string) $userAgent, 0, 250),
                'result_status' => 'pending',
            ]);

            $rows = $this->buildQuestionSet($exam->paper()->first(), $attempt->id);
            if (! $rows) {
                throw new ExamRuleException('The examination paper has no questions. Please inform the invigilator.');
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                AttemptQuestion::insert($chunk);
            }
            $attempt->update(['question_count' => count($rows)]);
            $this->logEvent($attempt, 'started', ['ip' => $ip]);
            Log::channel('exam')->info('attempt.started', ['attempt' => $attempt->id, 'exam' => $exam->id, 'user' => $user->id, 'questions' => count($rows)]);

            return $attempt;
        });
    }

    /**
     * Freeze the delivered question set: section/paper random subsets, question and option shuffling.
     */
    public function buildQuestionSet(Paper $paper, int $attemptId): array
    {
        $paperQuestions = $paper->questions()->with('options')->get();

        $sections = $paper->sections()->get()->keyBy('id');
        $groups = $paperQuestions->groupBy(fn ($pq) => $pq->paper_section_id ?? 0);

        // Order groups: unsectioned first, then by section order.
        $ordered = collect();
        $sectionOrder = collect([0])->merge($sections->sortBy('sort_order')->keys());
        foreach ($sectionOrder as $sid) {
            /** @var Collection $items */
            $items = ($groups[$sid] ?? collect())->sortBy('sort_order')->values();
            $pick = $sid ? $sections[$sid]->pick_count : null;
            if ($pick && $pick < $items->count()) {
                $items = $items->random($pick)->sortBy('sort_order')->values();
            }
            if ($paper->shuffle_questions) {
                $items = $items->shuffle();
            }
            $ordered = $ordered->merge($items);
        }

        $limit = $paper->questions_per_candidate;
        if ($limit && $limit < $ordered->count()) {
            $keep = $ordered->random($limit)->pluck('id')->flip();
            $ordered = $ordered->filter(fn ($pq) => isset($keep[$pq->id]))->values();
        }

        $now = now();
        $rows = [];
        foreach ($ordered->values() as $i => $pq) {
            $q = $pq;
            $optionIds = $q->options->pluck('id')->all();
            if ($optionIds && $paper->shuffle_options) {
                shuffle($optionIds);
            }
            $rows[] = [
                'exam_attempt_id' => $attemptId,
                'question_id' => $q->id,
                'paper_section_id' => $pq->paper_section_id,
                'position' => $i + 1,
                'option_order' => $optionIds ? json_encode($optionIds) : null,
                'marks' => (float) $q->marks,
                'negative_marks' => (float) $q->negative_marks,
                'is_marked_for_review' => false,
                'revision' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return $rows;
    }

    /** Student-safe payload (no answer keys, explanations or model answers). */
    public function payload(ExamAttempt $attempt): array
    {
        $attempt->loadMissing(['attemptQuestions.question.options', 'attemptQuestions.section', 'exam']);

        $questions = $attempt->attemptQuestions->map(function (AttemptQuestion $aq) {
            $q = $aq->question;
            $byId = $q->options->keyBy('id');
            $order = $aq->option_order ?: $q->options->pluck('id')->all();

            return [
                'id' => $aq->id,
                'n' => $aq->position,
                'section' => $aq->section?->title,
                'type' => $q->type,
                'body' => RichText::clean($q->body),
                'attachment' => $q->attachment_path ? route('attempt.attachment', [$aq->exam_attempt_id, $aq->id], false) : null,
                'attachment_is_image' => $q->attachment_path && preg_match('/\.(png|jpe?g|gif|webp)$/i', $q->attachment_path) === 1,
                'marks' => (float) $aq->marks,
                'negative' => (float) $aq->negative_marks,
                'options' => collect($order)->filter(fn ($id) => isset($byId[$id]))
                    ->values()->map(fn ($id, $i) => ['id' => (int) $id, 'label' => chr(65 + $i), 'body' => RichText::clean($byId[$id]->body)])->all(),
                'selected' => array_map('intval', $aq->selected_option_ids ?? []),
                'text' => (string) $aq->answer_text,
                'review' => (bool) $aq->is_marked_for_review,
                'rev' => (int) $aq->revision,
            ];
        })->values()->all();

        return [
            'attempt' => $attempt->id,
            'status' => $attempt->status,
            'deadline' => $attempt->deadline_at->toIso8601String(),
            'server_now' => now()->toIso8601String(),
            'remaining' => $attempt->secondsRemaining(),
            // Total time allowed; the timer rings show how much of it is left.
            'allowed' => max(1, (int) $attempt->started_at?->diffInSeconds($attempt->deadline_at, true)),
            'questions' => $questions,
        ];
    }

    /**
     * Persist one answer. Out-of-order retries are ignored using the client revision counter,
     * so a delayed older request can never overwrite a newer answer.
     *
     * @return array{saved: bool, rev: int, reason?: string}
     */
    public function saveAnswer(ExamAttempt $attempt, int $attemptQuestionId, array $data): array
    {
        if (! $attempt->isInProgress()) {
            throw new ExamRuleException('This examination has already been submitted.', 409);
        }
        if (now()->gt($attempt->deadline_at->copy()->addSeconds(self::SAVE_GRACE_SECONDS))) {
            throw new ExamRuleException('Time is over. Your answers up to the deadline have been kept.', 409);
        }

        $aq = AttemptQuestion::where('exam_attempt_id', $attempt->id)->whereKey($attemptQuestionId)
            ->with('question:id,type')->first();
        if (! $aq) {
            throw new ExamRuleException('Question not found in this examination.', 404);
        }

        $rev = (int) ($data['rev'] ?? 0);
        $update = ['revision' => $rev, 'updated_at' => now()];
        $type = $aq->question->type;

        if (array_key_exists('selected', $data)) {
            $allowed = array_map('intval', $aq->option_order ?? $aq->question->options()->pluck('id')->all());
            $selected = array_values(array_unique(array_map('intval', (array) $data['selected'])));
            if (array_diff($selected, $allowed)) {
                throw new ExamRuleException('Invalid answer option.', 422);
            }
            if ($type === 'mcq_single' && count($selected) > 1) {
                throw new ExamRuleException('Only one option may be selected.', 422);
            }
            sort($selected);
            $update['selected_option_ids'] = $selected ? json_encode($selected) : null;
            $update['answered_at'] = $selected ? now() : null;
        }
        if (array_key_exists('text', $data)) {
            // Written answers come from the answer editor as HTML and are sanitised like question content.
            $text = RichText::clean(mb_substr((string) $data['text'], 0, 60000)) ?? '';
            $update['answer_text'] = $text === '' ? null : $text;
            $update['answered_at'] = $text === '' ? null : now();
        }
        if (array_key_exists('review', $data)) {
            $update['is_marked_for_review'] = (bool) $data['review'];
        }

        $result = DB::transaction(function () use ($attempt, $aq, $rev, $update) {
            // The checks above used the attempt as loaded at the start of the request, which a
            // submission (by the candidate in another request, the time-out job, the violation
            // policy or an invigilator) may have changed since. Re-read it under a shared lock:
            // submit() holds an exclusive lock on the same row, so a save either commits before the
            // submission counts and scores the answers, or waits and is refused here. An answer can
            // therefore never change after its attempt was submitted.
            $locked = ExamAttempt::whereKey($attempt->id)->sharedLock()->first(['id', 'status', 'deadline_at']);
            if (! $locked || ! $locked->isInProgress()) {
                throw new ExamRuleException('This examination has already been submitted.', 409);
            }
            if (now()->gt($locked->deadline_at->copy()->addSeconds(self::SAVE_GRACE_SECONDS))) {
                throw new ExamRuleException('Time is over. Your answers up to the deadline have been kept.', 409);
            }

            if (AttemptQuestion::whereKey($aq->id)->where('revision', '<', $rev)->update($update)) {
                return ['saved' => true, 'rev' => $rev];
            }

            // Not written: the stored revision is the same or newer. A retry of a save that already
            // reached the server (its response was lost) finds its own answer stored, which is a success.
            // Otherwise another window or device saved this question in between: report what is stored,
            // so the browser never shows an answer as saved when it is not.
            $current = AttemptQuestion::whereKey($aq->id)->first(['id', 'selected_option_ids', 'answer_text', 'is_marked_for_review', 'revision']);
            $stored = [
                'selected' => array_map('intval', $current->selected_option_ids ?? []),
                'text' => (string) $current->answer_text,
                'review' => (bool) $current->is_marked_for_review,
            ];
            if ((int) $current->revision === $rev && $this->sameAnswer($stored, $update)) {
                return ['saved' => true, 'rev' => $rev];
            }

            return ['saved' => false, 'rev' => (int) $current->revision, 'reason' => 'stale', 'answer' => $stored];
        });
        $this->touch($attempt);

        return $result;
    }

    /** Whether the fields this save would write already hold the same values. */
    private function sameAnswer(array $stored, array $update): bool
    {
        if (array_key_exists('selected_option_ids', $update)
            && $stored['selected'] !== ($update['selected_option_ids'] ? json_decode($update['selected_option_ids'], true) : [])) {
            return false;
        }
        if (array_key_exists('answer_text', $update) && $stored['text'] !== (string) $update['answer_text']) {
            return false;
        }

        return ! array_key_exists('is_marked_for_review', $update) || $stored['review'] === $update['is_marked_for_review'];
    }

    /** Presence for live monitoring kept in cache to avoid a DB write per interaction. */
    public function touch(ExamAttempt $attempt): void
    {
        Cache::put('attempt.seen.'.$attempt->id, now()->getTimestamp(), 3600);
    }

    public function lastSeen(int $attemptId): ?int
    {
        return Cache::get('attempt.seen.'.$attemptId);
    }

    /**
     * Record a browser activity event and apply the exam's violation policy.
     *
     * @return array{count: int, warn: bool, action: ?string, message: ?string}
     */
    public function recordActivity(ExamAttempt $attempt, string $type, array $meta = [], ?string $clientTime = null): array
    {
        $exam = $attempt->exam;
        // Camera alerts count as violations only when the examination says so (camera_counts_as_violation).
        $cameraAlert = $exam->camera_monitoring && in_array($type, AttemptActivityEvent::CAMERA_ALERTS, true);
        $isViolation = in_array($type, AttemptActivityEvent::VIOLATION_TYPES, true) || ($cameraAlert && $exam->camera_counts_as_violation);
        $count = $attempt->violation_count;

        // Counted only while the attempt is still in progress in the database, not as loaded at the
        // start of the request: activity after a submission must not add to the candidate's record.
        $live = $isViolation && $attempt->isInProgress()
            && ExamAttempt::whereKey($attempt->id)->where('status', 'in_progress')->increment('violation_count') > 0;
        if ($live) {
            $count = (int) ExamAttempt::whereKey($attempt->id)->value('violation_count');
        }
        $wasInProgress = ExamAttempt::whereKey($attempt->id)->where('status', 'in_progress')->exists();
        $event = $this->logEvent($attempt, $type, $meta, $live ? $count : 0, $clientTime);
        $this->touch($attempt);

        $result = ['count' => $count, 'max' => (int) $exam->max_violations, 'warn' => false, 'action' => null, 'message' => null, 'event_id' => $event->id,
            'kind' => $cameraAlert ? 'camera' : 'activity', 'limit' => 'policy', 'tip' => $cameraAlert ? self::cameraTip($type) : null];
        if ($live) {
            $result = $this->applyViolationPolicy($attempt, $exam, $count, $cameraAlert ? $event : null, $result);
        }
        if ($cameraAlert && $wasInProgress && $result['action'] !== 'submitted' && (int) $exam->camera_max_alerts > 0) {
            $result = $this->applyCameraLimit($attempt, $exam, $event, $result);
        }

        return $result;
    }

    /** Warning, flag or automatic submission after a counted violation (the examination's activity policy). */
    private function applyViolationPolicy(ExamAttempt $attempt, Exam $exam, int $count, ?AttemptActivityEvent $cameraEvent, array $result): array
    {
        if ($count >= max(1, (int) $exam->violation_warning_threshold)) {
            $result['warn'] = true;
            $result['message'] = $cameraEvent
                ? self::cameraMessage($cameraEvent).' This counts as a violation, and the invigilator can see it.'
                : (string) app(SettingsService::class)->get('exam.violation_warning_text');
        }
        $max = (int) $exam->max_violations;
        if ($max > 0 && $count >= $max) {
            if ($exam->violation_action === 'auto_submit') {
                $this->submit($attempt->fresh(), 'violations');
                $result['action'] = 'submitted';
                $result['message'] = 'The maximum number of allowed violations was reached. Your examination has been submitted.';
            } elseif ($exam->violation_action === 'flag' && ! $attempt->flagged) {
                $attempt->forceFill(['flagged' => true])->save();
                $result['action'] = 'flagged';
                $result['message'] = 'The maximum number of allowed violations was reached. The invigilator has been notified.';
            }
        }

        return $result;
    }

    /**
     * camera_max_alerts: submit the attempt once the camera has raised this many alerts, independently of
     * the activity policy. The candidate is warned at every alert before the last.
     */
    private function applyCameraLimit(ExamAttempt $attempt, Exam $exam, AttemptActivityEvent $event, array $result): array
    {
        $limit = (int) $exam->camera_max_alerts;
        $alerts = AttemptActivityEvent::where('exam_attempt_id', $attempt->id)->whereIn('type', AttemptActivityEvent::CAMERA_ALERTS)->count();
        if ($alerts >= $limit) {
            if ($this->submit($attempt->fresh(), 'camera_alerts')) {
                $result['action'] = 'submitted';
                $result['message'] = 'The camera raised the maximum number of allowed alerts. Your examination has been submitted.';
            }

            return $result;
        }
        // The alert limit is the stronger consequence, so its counter is the one the candidate sees.
        $result['message'] = $result['warn'] ? $result['message'] : self::cameraMessage($event).' This has been recorded, and the invigilator can see it.';
        $result['warn'] = true;
        $result['count'] = $alerts;
        $result['max'] = $limit;
        $result['limit'] = 'camera';

        return $result;
    }

    /** The camera alert in the candidate's words. */
    private static function cameraMessage(AttemptActivityEvent $event): string
    {
        return match ($event->type) {
            'camera_unavailable' => 'Your camera is off or not available.',
            'camera_no_face' => 'The camera cannot see your face.',
            'camera_looking_away' => 'You have been looking away from the screen for a while.',
            'camera_multiple_faces' => 'The camera sees more than one face.',
            'camera_object' => 'The camera saw a '.(AttemptActivityEvent::CAMERA_OBJECTS[$event->meta['label'] ?? ''] ?? 'device').'.',
            default => $event->label().'.',
        };
    }

    /** What the candidate can do about a camera alert, shown with the warning. */
    private static function cameraTip(string $type): string
    {
        return match ($type) {
            'camera_unavailable' => 'Allow the camera for this site in your browser, then press the "Camera off" button at the top of the screen to turn it on.',
            'camera_no_face' => 'Sit facing the camera, with your face in good light and not covered.',
            'camera_looking_away' => 'Keep your eyes on the examination screen. Looking at the keyboard while you type is fine.',
            'camera_multiple_faces' => 'Only you should be in view of the camera.',
            'camera_object' => 'Put phones, books and other devices away, out of view.',
            default => '',
        };
    }

    public function logEvent(ExamAttempt $attempt, string $type, array $meta = [], int $sequence = 0, ?string $clientTime = null): AttemptActivityEvent
    {
        return AttemptActivityEvent::create([
            'exam_attempt_id' => $attempt->id, 'exam_id' => $attempt->exam_id, 'user_id' => $attempt->user_id,
            'type' => mb_substr($type, 0, 30), 'sequence' => $sequence, 'meta' => $meta ?: null,
            'client_time' => $clientTime ? rescue(fn () => Carbon::parse($clientTime), null, false) : null,
        ]);
    }

    /** Idempotent submission. Returns true when this call performed the submission. */
    public function submit(ExamAttempt $attempt, string $reason = 'student'): bool
    {
        $submitted = DB::transaction(function () use ($attempt, $reason) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isInProgress()) {
                return false;
            }
            $answered = AttemptQuestion::where('exam_attempt_id', $locked->id)->where('is_marked_for_review', false)
                ->where(fn ($q) => $q->whereNotNull('selected_option_ids')->orWhereNotNull('answer_text'))->count();
            $locked->forceFill([
                'status' => in_array($reason, ['timeout', 'violations', 'camera_alerts'], true) ? 'auto_submitted'
                    : ($reason === 'invigilator' ? 'terminated' : 'submitted'),
                'submitted_at' => now()->min($locked->deadline_at->copy()->addSeconds(self::SAVE_GRACE_SECONDS)),
                'submit_reason' => $reason,
                'answered_count' => $answered,
                'last_seen_at' => now(),
            ])->save();
            $this->logEvent($locked, 'submitted', ['reason' => $reason]);

            return true;
        });

        if ($submitted) {
            Log::channel('exam')->info('attempt.submitted', ['attempt' => $attempt->id, 'reason' => $reason]);
            EvaluateAttemptJob::dispatch($attempt->id)->afterCommit();
        }

        return $submitted;
    }

    /**
     * Submit one candidate's attempts whose time is over. Called when the candidate opens their pages,
     * so they never see "In progress / Continue" for an examination that has ended, even when the
     * scheduler (exams:finalize) has not run yet.
     */
    public function finalizeExpiredFor(User $user): int
    {
        $count = 0;
        ExamAttempt::where('user_id', $user->id)->where('status', 'in_progress')
            ->where('deadline_at', '<', now()->subSeconds(self::SAVE_GRACE_SECONDS))
            ->get()->each(function ($attempt) use (&$count) {
                $count += $this->submit($attempt, 'timeout') ? 1 : 0;
            });

        return $count;
    }

    /** Auto-submit attempts whose deadline has passed (scheduler). */
    public function finalizeExpired(): int
    {
        $count = 0;
        ExamAttempt::where('status', 'in_progress')
            ->where('deadline_at', '<', now()->subSeconds(self::SAVE_GRACE_SECONDS))
            ->orderBy('id')->chunkById(200, function ($attempts) use (&$count) {
                foreach ($attempts as $attempt) {
                    $count += $this->submit($attempt, 'timeout') ? 1 : 0;
                }
            });

        return $count;
    }
}
