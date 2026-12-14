<?php

namespace App\Services\Reports;

use App\Models\AttemptQuestion;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Report definitions. Each report returns column headings and a lazy row generator, so the same
 * code feeds the on-screen table and the Excel export without loading everything into memory.
 */
class ReportService
{
    public const REPORTS = [
        'exam-summary' => ['Examination summary', 'Candidates, attendance, averages and pass rates per examination.', ['from', 'to', 'course']],
        'question-analysis' => ['Question analysis', 'Facility (how many answered correctly) and discrimination of each question in one examination.', ['exam']],
        'attendance' => ['Attendance', 'Registered candidates of one examination with attendance and submission details.', ['exam']],
        'student-performance' => ['Student performance', 'Examinations taken, average percentage and passes per student.', ['from', 'to', 'course', 'group']],
        'activity' => ['Browser activity and incidents', 'Recorded browser events, flags, violation submissions and incidents per examination.', ['from', 'to']],
    ];

    public static function title(string $report): string
    {
        return self::REPORTS[$report][0] ?? throw new RuntimeException('Unknown report.');
    }

    /** @return array{columns: list<string>, rows: \Generator, count: int, chart: ?array} */
    public function build(string $report, array $f): array
    {
        return match ($report) {
            'exam-summary' => $this->examSummary($f),
            'question-analysis' => $this->questionAnalysis($f),
            'attendance' => $this->attendance($f),
            'student-performance' => $this->studentPerformance($f),
            'activity' => $this->activity($f),
            default => throw new RuntimeException('Unknown report.'),
        };
    }

    private function exams(array $f)
    {
        return Exam::query()->where('status', '!=', 'draft')
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('starts_at', '>=', Format::parseLocal($d.' 00:00')))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('starts_at', '<=', Format::parseLocal($d.' 23:59:59')))
            ->when($f['course'] ?? null, fn ($q, $c) => $q->where('course_id', $c));
    }

    private function examSummary(array $f): array
    {
        $q = $this->exams($f)->with('course:id,name')->withCount(['registrations as registered' => fn ($w) => $w->where('status', 'approved')])->orderByDesc('starts_at');
        $stats = ExamAttempt::whereIn('exam_id', (clone $q)->pluck('id'))->where('status', '!=', 'in_progress')
            ->groupBy('exam_id')->selectRaw('exam_id, COUNT(DISTINCT user_id) attended, AVG(percentage) avg_pct, MAX(score) max_s, MIN(score) min_s, SUM(passed = 1) passed, SUM(passed = 0) failed, SUM(result_status = "published") published')
            ->get()->keyBy('exam_id');
        $chart = [];

        $rows = (function () use ($q, $stats, &$chart) {
            foreach ($q->lazy(200) as $e) {
                $s = $stats[$e->id] ?? null;
                $att = (int) ($s->attended ?? 0);
                yield [$e->code, $e->title, $e->course?->name, Format::dateTime($e->starts_at), $e->registered, $att, max(0, $e->registered - $att),
                    $s ? round((float) $s->avg_pct, 1) : null, $s?->max_s !== null ? (float) $s->max_s : null, $s?->min_s !== null ? (float) $s->min_s : null,
                    (int) ($s->passed ?? 0), (int) ($s->failed ?? 0), ($s && ($s->passed + $s->failed) > 0) ? round($s->passed / ($s->passed + $s->failed) * 100, 1) : null, (int) ($s->published ?? 0)];
            }
        })();

        return ['columns' => ['Code', 'Examination', 'Course', 'Starts', 'Registered', 'Attended', 'Absent', 'Average %', 'Highest', 'Lowest', 'Passed', 'Failed', 'Pass rate %', 'Published'],
            'rows' => $rows, 'count' => (clone $q)->count(), 'chart' => null];
    }

    private function exam(array $f): Exam
    {
        return Exam::findOrFail((int) ($f['exam'] ?? 0));
    }

    /**
     * Facility index = correct / delivered. Discrimination = facility in the top 27% of candidates
     * (by total score) minus facility in the bottom 27%. Objective questions only for these indices.
     */
    private function questionAnalysis(array $f): array
    {
        $exam = $this->exam($f);
        $attempts = ExamAttempt::where('exam_id', $exam->id)->where('status', '!=', 'in_progress')->orderByDesc('score')->pluck('id')->values();
        $n = $attempts->count();
        $k = (int) max(1, round($n * 0.27));
        $top = $attempts->take($k)->flip();
        $bottom = $attempts->reverse()->take($k)->flip();

        $agg = [];
        AttemptQuestion::whereIn('exam_attempt_id', $attempts)->select(['exam_attempt_id', 'question_id', 'is_correct', 'awarded_marks', 'marks', 'selected_option_ids', 'answer_text', 'is_marked_for_review'])
            ->orderBy('id')->chunk(2000, function ($chunk) use (&$agg, $top, $bottom) {
                foreach ($chunk as $aq) {
                    $a = &$agg[$aq->question_id];
                    $a ??= ['n' => 0, 'answered' => 0, 'correct' => 0, 'wrong' => 0, 'marks' => 0.0, 'max' => 0.0, 'tn' => 0, 'tc' => 0, 'bn' => 0, 'bc' => 0];
                    $a['n']++;
                    $a['answered'] += $aq->isScorable() ? 1 : 0;
                    $a['correct'] += $aq->is_correct === true ? 1 : 0;
                    $a['wrong'] += $aq->is_correct === false ? 1 : 0;
                    $a['marks'] += (float) $aq->awarded_marks;
                    $a['max'] += (float) $aq->marks;
                    if (isset($top[$aq->exam_attempt_id])) {
                        $a['tn']++;
                        $a['tc'] += $aq->is_correct === true ? 1 : 0;
                    }
                    if (isset($bottom[$aq->exam_attempt_id])) {
                        $a['bn']++;
                        $a['bc'] += $aq->is_correct === true ? 1 : 0;
                    }
                    unset($a);
                }
            });
        $questions = Question::whereIn('id', array_keys($agg))->get(['id', 'type', 'body', 'position'])->keyBy('id');
        $chart = ['labels' => [], 'facility' => []];
        $rows = [];
        foreach ($agg as $qid => $a) {
            $q = $questions[$qid] ?? null;
            $objective = $q && in_array($q->type, ['mcq_single', 'mcq_multiple'], true);
            $facility = $objective && $a['n'] ? round($a['correct'] / $a['n'] * 100, 1) : null;
            $disc = $objective && $a['tn'] && $a['bn'] ? round($a['tc'] / $a['tn'] - $a['bc'] / $a['bn'], 2) : null;
            $rows[] = [$qid, $q ? Question::TYPES[$q->type] : '?', $q ? mb_substr(trim(html_entity_decode(strip_tags($q->body))), 0, 150) : '(deleted)', $q?->position, $a['n'], $a['answered'], $a['correct'], $a['wrong'], $a['n'] - $a['answered'],
                $facility, $disc, $a['n'] ? round($a['marks'] / $a['n'], 2) : null, $facility === null ? '' : ($facility >= 90 ? 'Very easy' : ($facility <= 20 ? 'Very hard' : '')).($disc !== null && $disc < 0.1 ? ($facility !== null && ($facility >= 90 || $facility <= 20) ? '; ' : '').'Low discrimination – review' : '')];
        }
        usort($rows, fn ($x, $y) => $x[0] <=> $y[0]);
        foreach ($rows as $r) {
            if ($r[9] !== null) {
                $chart['labels'][] = '#'.$r[0];
                $chart['facility'][] = $r[9];
            }
        }

        return ['columns' => ['Question ID', 'Type', 'Question', 'Position in paper', 'Delivered', 'Answered', 'Correct', 'Wrong', 'Blank', 'Facility %', 'Discrimination', 'Average marks', 'Flags'],
            'rows' => (fn () => yield from $rows)(), 'count' => count($rows),
            'chart' => $chart['labels'] ? ['type' => 'bar', 'series' => [['name' => 'Facility %', 'data' => $chart['facility']]], 'categories' => $chart['labels']] : null,
            'note' => "{$n} submitted attempt(s); top/bottom groups of {$k} candidate(s). Discrimination below 0.1 suggests the question does not separate stronger from weaker candidates."];
    }

    private function attendance(array $f): array
    {
        $exam = $this->exam($f);
        $q = DB::table('exam_registrations as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('exam_attempts as a', fn ($j) => $j->on('a.user_id', '=', 'r.user_id')->where('a.exam_id', '=', $exam->id))
            ->leftJoin('student_profiles as sp', 'sp.user_id', '=', 'r.user_id')
            ->leftJoin('exam_rooms as rm', 'rm.id', '=', 'r.exam_room_id')
            ->where('r.exam_id', $exam->id)->where('r.status', '!=', 'cancelled')
            ->orderBy('u.name')
            ->select(['u.name', 'u.username', 'sp.registration_no', 'r.status as reg', 'r.seat_no', 'rm.name as room', 'a.status', 'a.started_at', 'a.submitted_at', 'a.submit_reason', 'a.ip_address']);

        return ['columns' => ['Student', 'Username', 'Registration No', 'Registration', 'Seat', 'Room', 'Attendance', 'Started', 'Submitted', 'Submission', 'IP address'],
            'rows' => (function () use ($q) {
                foreach ($q->cursor() as $r) {
                    yield [$r->name, $r->username, $r->registration_no, $r->reg, $r->seat_no, $r->room, $r->status ? 'Present' : 'Absent',
                        $r->started_at ? Format::dateTime($r->started_at) : null, $r->submitted_at ? Format::dateTime($r->submitted_at) : null, $r->submit_reason, $r->ip_address];
                }
            })(), 'count' => (clone $q)->count(), 'chart' => null];
    }

    private function studentPerformance(array $f): array
    {
        $examIds = $this->exams($f)->pluck('id');
        $q = User::students()->with(['profile:id,user_id,registration_no', 'enrollments' => fn ($e) => $e->active()->with(['course:id,code', 'group:id,name'])])
            ->when($f['group'] ?? null, fn ($w, $g) => $w->whereHas('enrollments', fn ($e) => $e->active()->where('student_group_id', $g)))
            ->when($f['course'] ?? null, fn ($w, $c) => $w->whereHas('enrollments', fn ($e) => $e->active()->where('course_id', $c)))
            ->whereHas('attempts', fn ($a) => $a->whereIn('exam_id', $examIds)->where('status', '!=', 'in_progress'))
            ->orderBy('name');
        $stats = ExamAttempt::whereIn('exam_id', $examIds)->where('status', '!=', 'in_progress')->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) taken, AVG(percentage) avg_pct, MAX(percentage) best, MIN(percentage) worst, SUM(passed = 1) passed, SUM(passed = 0) failed, SUM(violation_count) events')
            ->get()->keyBy('user_id');

        return ['columns' => ['Student', 'Username', 'Registration No', 'Course', 'Group', 'Exams taken', 'Average %', 'Best %', 'Lowest %', 'Passed', 'Failed', 'Browser events'],
            'rows' => (function () use ($q, $stats) {
                foreach ($q->lazy(500) as $u) {
                    $s = $stats[$u->id] ?? null;
                    yield [$u->name, $u->username, $u->profile?->registration_no, $u->enrollments->pluck('course.code')->filter()->join(', '), $u->enrollments->pluck('group.name')->filter()->join(', '), (int) ($s->taken ?? 0),
                        $s ? round((float) $s->avg_pct, 1) : null, $s ? (float) $s->best : null, $s ? (float) $s->worst : null, (int) ($s->passed ?? 0), (int) ($s->failed ?? 0), (int) ($s->events ?? 0)];
                }
            })(), 'count' => (clone $q)->count(), 'chart' => null,
            'note' => 'Includes unpublished results; for internal use only.'];
    }

    private function activity(array $f): array
    {
        $q = $this->exams($f)->orderByDesc('starts_at')->withCount([
            'attempts as attempts_n' => fn ($w) => $w->where('status', '!=', 'in_progress'),
            'attempts as with_events' => fn ($w) => $w->where('violation_count', '>', 0),
            'attempts as flagged_n' => fn ($w) => $w->where('flagged', true),
            'attempts as violation_submits' => fn ($w) => $w->where('submit_reason', 'violations'),
            'attempts as terminated_n' => fn ($w) => $w->where('status', 'terminated'),
            'incidents as incidents_n',
        ])->withSum('attempts as events_total', 'violation_count');

        return ['columns' => ['Code', 'Examination', 'Starts', 'Submitted attempts', 'Candidates with events', 'Total events', 'Flagged', 'Auto-submitted (violations)', 'Ended by invigilator', 'Incidents'],
            'rows' => (function () use ($q) {
                foreach ($q->lazy(200) as $e) {
                    yield [$e->code, $e->title, Format::dateTime($e->starts_at), $e->attempts_n, $e->with_events, (int) $e->events_total, $e->flagged_n, $e->violation_submits, $e->terminated_n, $e->incidents_n];
                }
            })(), 'count' => (clone $q)->count(), 'chart' => null];
    }
}
