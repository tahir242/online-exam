<?php

namespace App\Http\Controllers;

use App\Jobs\EvaluateAttemptJob;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Services\Exam\ResultService;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Result review, verification, approval, publication and withholding (staff). */
class ResultController extends Controller
{
    public function __construct(private ResultService $results) {}

    public function index(Request $request): View
    {
        $exams = Exam::whereHas('attempts')->with('paper:id,total_marks')
            ->withCount([
                'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress'),
                'attempts as evaluating_count' => fn ($q) => $q->where('result_status', 'evaluating'),
                'attempts as review_count' => fn ($q) => $q->whereIn('result_status', ['under_review', 'verified', 'approved']),
                'attempts as published_count' => fn ($q) => $q->where('result_status', 'published'),
                'attempts as withheld_count' => fn ($q) => $q->where('result_status', 'withheld'),
            ])
            ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%$t%")->orWhere('code', 'like', "%$t%")))
            ->orderByDesc('starts_at')->paginate(25)->withQueryString();

        return view('results.index', ['exams' => $exams]);
    }

    private function attemptsQuery(Request $request, Exam $exam)
    {
        return $exam->attempts()->with(['user:id,name,username', 'user.profile:id,user_id,registration_no'])->where('status', '!=', 'in_progress')
            ->when($request->input('status'), fn ($q, $s) => $q->where('result_status', $s))
            ->when($request->input('passed') === 'yes', fn ($q) => $q->where('passed', true))
            ->when($request->input('passed') === 'no', fn ($q) => $q->where('passed', false))
            ->when($request->string('q')->trim()->value(), fn ($q, $t) => $q->whereHas('user', fn ($u) => $u->search($t)));
    }

    public function exam(Request $request, Exam $exam): View
    {
        Gate::authorize('view', $exam);
        $finished = $exam->attempts()->where('status', '!=', 'in_progress');
        $stats = (clone $finished)->selectRaw('COUNT(*) n, AVG(score) avg, MAX(score) max, MIN(score) min, SUM(passed = 1) passed, SUM(passed = 0) failed')->first();
        $sort = in_array($request->input('sort'), ['score', 'name', 'submitted_at'], true) ? $request->input('sort') : 'score';
        $q = $this->attemptsQuery($request, $exam);
        $q = $sort === 'name' ? $q->join('users', 'users.id', '=', 'exam_attempts.user_id')->orderBy('users.name')->select('exam_attempts.*') : $q->orderByDesc($sort);

        return view('results.exam', [
            'exam' => $exam->load('paper'),
            'attempts' => $q->paginate(50)->withQueryString(),
            'stats' => $stats,
            'byStatus' => (clone $finished)->selectRaw('result_status, COUNT(*) n')->groupBy('result_status')->pluck('n', 'result_status'),
            'distribution' => $this->distribution($exam),
            'registered' => $exam->registrations()->where('status', 'approved')->count(),
        ]);
    }

    /** Score distribution in 10% bands for the chart. */
    private function distribution(Exam $exam): array
    {
        $bands = array_fill(0, 10, 0);
        foreach ($exam->attempts()->where('status', '!=', 'in_progress')->whereNotNull('percentage')->pluck('percentage') as $p) {
            $bands[min(9, max(0, (int) floor((float) $p / 10)))]++;
        }

        return $bands;
    }

    public function export(Request $request, Exam $exam, AuditLogger $audit): BinaryFileResponse
    {
        Gate::authorize('view', $exam);
        $audit->log('results.exported', $exam);
        $statuses = ExamAttempt::RESULT_STATUSES;

        return Spreadsheet::download($exam->code.'-results.xlsx',
            ['Rank', 'Student', 'Username', 'Reference No', 'Started', 'Submitted', 'Submission', 'Answered', 'Correct', 'Incorrect', 'Unanswered', 'Score', 'Max', 'Percentage', 'Result', 'Status', 'Browser events', 'Flagged'],
            (function () use ($request, $exam, $statuses) {
                $rank = 0;
                foreach ($this->attemptsQuery($request, $exam)->orderByDesc('score')->lazy(500) as $a) {
                    yield [++$rank, $a->user->name, $a->user->username, $a->user->profile?->registration_no, $a->started_at, $a->submitted_at, $a->submit_reason,
                        $a->answered_count, $a->correct_count, $a->incorrect_count, $a->unanswered_count, (float) $a->score, (float) $a->max_score, (float) $a->percentage,
                        $a->passed === null ? '' : ($a->passed ? 'Pass' : 'Fail'), $statuses[$a->result_status] ?? $a->result_status, $a->violation_count, $a->flagged ? 'yes' : 'no'];
                }
            })(), [6, 28, 18, 16, 18, 18, 12, 9, 9, 9, 10, 8, 8, 10, 8, 16, 10, 8]);
    }

    public function bulkAction(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('view', $exam);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(ResultService::TRANSITIONS))],
            'ids' => ['nullable', 'array'], 'ids.*' => ['integer'],
            'scope' => ['required', 'in:selected,eligible'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        [$from] = ResultService::TRANSITIONS[$data['action']];
        $q = $exam->attempts()->where('status', '!=', 'in_progress')->whereIn('result_status', $from);
        if ($data['scope'] === 'selected') {
            if (empty($data['ids'])) {
                return back()->with('error', 'Select at least one result.');
            }
            $q->whereIn('id', $data['ids']);
        }
        $done = 0;
        $errors = [];
        foreach ($q->get() as $a) {
            try {
                $this->results->transition($a, $data['action'], $request->user(), $data['note'] ?? null);
                $done++;
            } catch (ExamRuleException $e) {
                $errors[$e->getMessage()] = ($errors[$e->getMessage()] ?? 0) + 1;
            }
        }
        $msg = "{$done} result(s) updated.";
        foreach ($errors as $m => $n) {
            $msg .= " {$n} skipped: {$m}";
        }

        return back()->with($done ? 'success' : 'error', $msg);
    }

    /** Re-score all submitted attempts (e.g. after fixing an answer key or changing negative marking). */
    public function recalculate(Request $request, Exam $exam, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('update', $exam);
        // Approved results (including withheld ones approved before) keep their approved scores.
        $ids = $exam->attempts()->where('status', '!=', 'in_progress')->whereNotIn('result_status', ['published', 'approved'])
            ->whereNull('approved_at')->pluck('id');
        if ($ids->count() <= 200) {
            foreach ($ids as $id) {
                $this->results->evaluate(ExamAttempt::find($id), $request->user()->id, true);
            }
            $msg = "{$ids->count()} result(s) recalculated.";
        } else {
            foreach ($ids as $id) {
                EvaluateAttemptJob::dispatch($id);
            }
            $msg = "{$ids->count()} result(s) queued for recalculation.";
        }
        $audit->log('results.recalculated', $exam, [], ['count' => $ids->count()]);

        return back()->with('success', $msg.' Approved and published results are not changed; re-open them first if needed.');
    }

    public function attempt(ExamAttempt $attempt): View
    {
        Gate::authorize('viewStaff', $attempt);
        $attempt->load(['exam', 'user', 'attemptQuestions.question.options', 'attemptQuestions.evaluations']);

        return view('results.attempt', ['attempt' => $attempt]);
    }

    public function action(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        Gate::authorize('viewStaff', $attempt);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(ResultService::TRANSITIONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $this->results->transition($attempt, $data['action'], $request->user(), $data['note'] ?? null);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Result updated.');
    }
}
