<?php

namespace App\Http\Controllers;

use App\Models\AttemptQuestion;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Services\Exam\ExamRuleException;
use App\Services\Exam\ResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Manual marking of subjective answers (and objective answers without an answer key).
 * Examiners see examinations assigned to them; moderators (evaluation.moderate) see all.
 */
class EvaluationController extends Controller
{
    public function __construct(private ResultService $results) {}

    private function evaluableExams(Request $request)
    {
        $user = $request->user();
        // Only moderators mark across every examination; examiners see the ones they are assigned to.
        $all = $user->can('evaluation.moderate');

        return Exam::query()->when(! $all, fn ($q) => $q->whereHas('examiners', fn ($w) => $w->where('users.id', $user->id)));
    }

    public function index(Request $request): View
    {
        $exams = $this->evaluableExams($request)
            ->whereHas('attempts', fn ($q) => $q->where('status', '!=', 'in_progress'))
            ->withCount([
                'attempts as pending_count' => fn ($q) => $q->where('status', '!=', 'in_progress')->where('pending_evaluation_count', '>', 0),
                'attempts as finished_count' => fn ($q) => $q->where('status', '!=', 'in_progress'),
            ])
            ->orderByDesc('pending_count')->orderByDesc('starts_at')->paginate(25);

        return view('evaluation.index', ['exams' => $exams]);
    }

    public function exam(Request $request, Exam $exam): View
    {
        Gate::authorize('evaluate', $exam);
        $filter = $request->input('show', 'pending');
        $attempts = $exam->attempts()->with(['user:id,name,username', 'user.profile:id,user_id,registration_no'])->where('status', '!=', 'in_progress')
            ->when($filter === 'pending', fn ($q) => $q->where('pending_evaluation_count', '>', 0))
            ->orderByDesc('pending_evaluation_count')->orderBy('id')->paginate(50)->withQueryString();

        return view('evaluation.exam', [
            'exam' => $exam, 'attempts' => $attempts, 'filter' => $filter,
            'totalPending' => $exam->attempts()->where('status', '!=', 'in_progress')->sum('pending_evaluation_count'),
        ]);
    }

    public function attempt(Request $request, ExamAttempt $attempt): View
    {
        Gate::authorize('evaluate', $attempt->exam);
        abort_if($attempt->isInProgress(), 409, 'This attempt is still in progress.');
        $attempt->load(['exam', 'user', 'attemptQuestions' => fn ($q) => $q->orderBy('position'), 'attemptQuestions.question.options', 'attemptQuestions.evaluations.evaluator:id,name']);
        $next = $attempt->exam->attempts()->where('status', '!=', 'in_progress')->where('pending_evaluation_count', '>', 0)
            ->where('id', '!=', $attempt->id)->orderBy('id')->value('id');

        return view('evaluation.attempt', [
            'attempt' => $attempt,
            'onlyPending' => $request->boolean('pending', $attempt->pending_evaluation_count > 0),
            'nextId' => $next,
            'locked' => in_array($attempt->result_status, ['approved', 'published'], true) || $attempt->approved_at !== null,
        ]);
    }

    public function mark(Request $request, AttemptQuestion $attemptQuestion): RedirectResponse
    {
        $attempt = $attemptQuestion->attempt;
        Gate::authorize('evaluate', $attempt->exam);
        $data = $request->validate([
            'marks' => ['required', 'numeric', 'min:0', 'max:'.(float) $attemptQuestion->marks],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $stage = $attemptQuestion->evaluated_by && $attemptQuestion->evaluated_by !== $request->user()->id && $request->user()->can('evaluation.moderate')
            ? 'moderation' : 'marking';
        try {
            $this->results->mark($attemptQuestion, round((float) $data['marks'], 2), $data['comment'] ?? null, $request->user(), $stage);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect(url()->previous().'#q'.$attemptQuestion->position)->with('success', 'Marks saved for question '.$attemptQuestion->position.'.');
    }
}
