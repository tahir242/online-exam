<?php

namespace App\Http\Controllers;

use App\Models\AiMarkSuggestion;
use App\Models\AttemptQuestion;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Services\Ai\AiManager;
use App\Services\Ai\MarkingAssistant;
use App\Services\Exam\ExamRuleException;
use App\Services\Exam\ResultService;
use Illuminate\Database\Eloquent\Builder;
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
    /** Answers sent for suggestions by one request. */
    private const SUGGESTION_LIMIT = 200;

    public function __construct(private ResultService $results, private AiManager $ai, private MarkingAssistant $assistant) {}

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
            ->withCount([
                'attemptQuestions as suggested_count' => fn ($q) => $this->withSuggestion($q, [AiMarkSuggestion::STATUS_READY]),
                'attemptQuestions as suggesting_count' => fn ($q) => $this->withSuggestion($q, [AiMarkSuggestion::STATUS_QUEUED, AiMarkSuggestion::STATUS_PROCESSING]),
            ])
            ->when($filter === 'pending', fn ($q) => $q->where('pending_evaluation_count', '>', 0))
            ->orderByDesc('pending_evaluation_count')->orderBy('id')->paginate(50)->withQueryString();

        return view('evaluation.exam', [
            'exam' => $exam, 'attempts' => $attempts, 'filter' => $filter,
            'aiProvider' => $this->ai->providerFor(AiManager::MARKING),
            'suggestable' => min(self::SUGGESTION_LIMIT, $this->suggestable($exam)->count()),
            'totalPending' => $exam->attempts()->where('status', '!=', 'in_progress')->sum('pending_evaluation_count'),
        ]);
    }

    public function attempt(Request $request, ExamAttempt $attempt): View
    {
        Gate::authorize('evaluate', $attempt->exam);
        abort_if($attempt->isInProgress(), 409, 'This attempt is still in progress.');
        $attempt->load(['exam', 'user', 'attemptQuestions' => fn ($q) => $q->orderBy('position'), 'attemptQuestions.question.options', 'attemptQuestions.evaluations.evaluator:id,name',
            'attemptQuestions.aiSuggestion.provider:id,name,timeout_seconds']);
        $next = $attempt->exam->attempts()->where('status', '!=', 'in_progress')->where('pending_evaluation_count', '>', 0)
            ->where('id', '!=', $attempt->id)->orderBy('id')->value('id');

        return view('evaluation.attempt', [
            'attempt' => $attempt,
            'onlyPending' => $request->boolean('pending', $attempt->pending_evaluation_count > 0),
            'nextId' => $next,
            'aiMarking' => $this->ai->available(AiManager::MARKING),
            'assistant' => $this->assistant,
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
            'suggestion_id' => ['nullable', 'integer'],
        ]);
        $stage = $attemptQuestion->evaluated_by && $attemptQuestion->evaluated_by !== $request->user()->id && $request->user()->can('evaluation.moderate')
            ? 'moderation' : 'marking';
        try {
            $this->results->mark($attemptQuestion, round((float) $data['marks'], 2), $data['comment'] ?? null, $request->user(), $stage);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
        // Records the examiner's decision on the suggestion that was on the screen.
        $suggestion = empty($data['suggestion_id']) ? null : AiMarkSuggestion::where('attempt_question_id', $attemptQuestion->id)
            ->where('status', AiMarkSuggestion::STATUS_READY)->find($data['suggestion_id']);
        $suggestion?->update([
            'status' => abs((float) $suggestion->suggested_marks - round((float) $data['marks'], 2)) < 0.001 ? AiMarkSuggestion::STATUS_ACCEPTED : AiMarkSuggestion::STATUS_CHANGED,
            'reviewed_by' => $request->user()->id, 'reviewed_at' => now(),
        ]);

        return redirect(url()->previous().'#q'.$attemptQuestion->position)->with('success', 'Marks saved for question '.$attemptQuestion->position.'.');
    }

    public function suggestForExam(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('evaluate', $exam);
        $answers = $this->suggestable($exam)->with('question')->orderBy('id')->limit(self::SUGGESTION_LIMIT)->get();

        return $this->requestSuggestions($request, $exam, $answers);
    }

    public function suggestForAttempt(Request $request, ExamAttempt $attempt): RedirectResponse
    {
        Gate::authorize('evaluate', $attempt->exam);
        $this->assertMarkable($attempt);

        return $this->requestSuggestions($request, $attempt->exam, $attempt->attemptQuestions()->with('question')->whereNull('awarded_marks')->get());
    }

    public function suggestForAnswer(Request $request, AttemptQuestion $attemptQuestion): RedirectResponse
    {
        Gate::authorize('evaluate', $attemptQuestion->attempt->exam);
        $this->assertMarkable($attemptQuestion->attempt);
        if ($reason = $this->assistant->blockedReason($attemptQuestion)) {
            return back()->with('error', $reason);
        }

        return $this->requestSuggestions($request, $attemptQuestion->attempt->exam, [$attemptQuestion], '#q'.$attemptQuestion->position);
    }

    public function dismissSuggestion(Request $request, AiMarkSuggestion $suggestion): RedirectResponse
    {
        Gate::authorize('evaluate', $suggestion->attemptQuestion->attempt->exam);
        if (in_array($suggestion->status, [AiMarkSuggestion::STATUS_READY, AiMarkSuggestion::STATUS_FAILED], true) || $suggestion->isRunning()) {
            $suggestion->update(['status' => AiMarkSuggestion::STATUS_DISMISSED, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        }

        return redirect(url()->previous().'#q'.$suggestion->attemptQuestion->position);
    }

    /**
     * Unmarked written answers without a suggestion that is ready or on its way.
     *
     * @return Builder<AttemptQuestion>
     */
    private function suggestable(Exam $exam): Builder
    {
        return AttemptQuestion::query()->whereNull('awarded_marks')
            ->whereHas('attempt', fn ($q) => $q->where('exam_id', $exam->id)->where('status', '!=', 'in_progress'))
            ->whereHas('question', fn ($q) => $q->whereIn('type', [Question::TYPE_SHORT, Question::TYPE_LONG]))
            ->whereDoesntHave('aiSuggestion', fn ($q) => $q->whereIn('status', [AiMarkSuggestion::STATUS_QUEUED, AiMarkSuggestion::STATUS_READY]));
    }

    /** @param  list<string>  $statuses */
    private function withSuggestion(Builder $answers, array $statuses): Builder
    {
        return $answers->whereNull('awarded_marks')->whereHas('aiSuggestion', fn ($q) => $q->whereIn('status', $statuses));
    }

    private function assertMarkable(ExamAttempt $attempt): void
    {
        abort_if($attempt->isInProgress(), 409, 'This attempt is still in progress.');
        abort_if(in_array($attempt->result_status, ['approved', 'published'], true) || $attempt->approved_at !== null, 409, 'This result is already approved or published.');
    }

    /** @param  iterable<AttemptQuestion>  $answers */
    private function requestSuggestions(Request $request, Exam $exam, iterable $answers, string $anchor = ''): RedirectResponse
    {
        try {
            $queued = $this->assistant->request($exam, $answers, $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect(url()->previous().$anchor)->with($queued ? 'success' : 'info', $queued
            ? "Marks are being suggested for {$queued} answer(s). Nothing is scored until you save the marks yourself."
            : 'There are no further answers to suggest marks for. Answers need an answer key, and ones with a waiting suggestion are skipped.');
    }
}
