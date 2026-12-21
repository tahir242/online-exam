<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaperGenerationRequest;
use App\Models\AiPaperDraft;
use App\Models\AiProvider;
use App\Models\Course;
use App\Models\Paper;
use App\Services\Ai\AiManager;
use App\Services\Ai\PaperDraftService;
use App\Services\Ai\PaperPlanner;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperImportService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Generate questions with AI: instructions and structure → progress → review → draft paper. */
class PaperGenerationController extends Controller
{
    public function __construct(private PaperDraftService $drafts, private AiManager $ai) {}

    public function create(Request $request): View|RedirectResponse
    {
        $target = $request->integer('paper') ? Paper::findOrFail($request->integer('paper')) : null;
        $target ? Gate::authorize('update', $target) : Gate::authorize('create', Paper::class);
        if (! $provider = $this->ai->providerFor(AiManager::GENERATION)) {
            return redirect()->route($target ? 'admin.papers.show' : 'admin.papers.index', $target ? [$target] : [])
                ->with('warning', 'Generating questions with AI is switched off in the settings.');
        }

        return view('admin.papers.ai.create', [
            'target' => $target,
            'paper' => $target ?? new Paper(['duration_minutes' => app(SettingsService::class)->get('exam.default_duration_minutes', 60),
                'shuffle_questions' => false, 'shuffle_options' => false]),
            'courses' => Course::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
            'providers' => $this->ai->enabledProviders()->mapWithKeys(fn (AiProvider $p) => [$p->key => $p->name.' – '.$p->default_model]),
            'provider' => $provider->key,
            'workerStopped' => $this->ai->workerStopped(),
            'recent' => AiPaperDraft::where('user_id', $request->user()->id)->latest('id')->limit(5)->get(),
        ]);
    }

    /** Start reading the paper setup out of the instructions. */
    public function plan(Request $request, PaperPlanner $planner): JsonResponse
    {
        Gate::authorize('create', Paper::class);
        abort_unless($this->ai->available(AiManager::GENERATION), 409, 'Generating questions with AI is switched off in the settings.');
        $data = $request->validate([
            'prompt' => ['required', 'string', 'min:10', 'max:30000'],
            'provider' => ['required', 'string', Rule::exists('ai_providers', 'key')->where('is_enabled', true)],
        ], [], ['prompt' => 'instructions for the AI']);
        $id = $planner->request(AiProvider::where('key', $data['provider'])->firstOrFail(), $data['prompt'], $request->user());

        return response()->json(['url' => route('admin.papers.ai.plan.status', $id)], 202);
    }

    /** Polled while the instructions are read. */
    public function planStatus(Request $request, PaperPlanner $planner, string $plan): JsonResponse
    {
        Gate::authorize('create', Paper::class);

        return response()->json($planner->result($plan, $request->user()) ?? abort(404));
    }

    public function store(PaperGenerationRequest $request): RedirectResponse
    {
        if (! $this->ai->available(AiManager::GENERATION)) {
            return back()->withInput()->with('error', 'Generating questions with AI is switched off in the settings.');
        }
        try {
            $draft = $this->drafts->request(AiProvider::where('key', $request->validated('provider'))->firstOrFail(),
                $request->validated('prompt'), $request->parameters(), $request->target(), $request->user());
        } catch (ExamRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.ai.show', $draft);
    }

    public function show(Request $request, AiPaperDraft $draft): View
    {
        $this->ownDraft($request, $draft);
        $draft->load(['paper', 'provider']);
        $target = empty($draft->parameters['paper']) ? $draft->paper : null;
        $existing = $target ? $target->questions()->get(['id', 'type', 'body'])
            ->mapWithKeys(fn ($q) => [PaperImportService::fingerprint($q->type, $q->body) => true]) : collect();

        return view('admin.papers.ai.show', [
            'draft' => $draft, 'target' => $target,
            'questions' => collect($draft->questions ?? [])->map(fn ($q) => $q + ['duplicate' => $existing->has(PaperImportService::fingerprint($q['type'], $q['body']))]),
            'canKeys' => $request->user()->can('papers.keys'),
        ]);
    }

    /** Polled by the progress page. */
    public function status(Request $request, AiPaperDraft $draft): JsonResponse
    {
        $this->ownDraft($request, $draft);

        return response()->json(['running' => $draft->isRunning() && ! $draft->isStalled(), 'status' => $draft->status,
            'generated' => count($draft->questions ?? []), 'total' => $draft->question_count]);
    }

    public function resume(Request $request, AiPaperDraft $draft): RedirectResponse
    {
        $this->ownDraft($request, $draft);
        if (! $this->ai->available(AiManager::GENERATION)) {
            return back()->with('error', 'Generating questions with AI is switched off in the settings.');
        }
        try {
            $this->drafts->resume($draft);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.ai.show', $draft);
    }

    public function apply(Request $request, AiPaperDraft $draft): RedirectResponse
    {
        $this->ownDraft($request, $draft);
        $data = $request->validate(['slots' => ['required', 'array'], 'slots.*' => ['integer']], ['slots.required' => 'Select at least one question.']);
        if (empty($draft->parameters['paper']) && $draft->paper) {
            Gate::authorize('update', $draft->paper);
        }
        try {
            $paper = $this->drafts->apply($draft, array_map('intval', $data['slots']), $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.show', $paper)
            ->with('success', count($data['slots']).' question(s) added to the draft. Check and edit them, then submit the paper for review.');
    }

    public function destroy(Request $request, AiPaperDraft $draft): RedirectResponse
    {
        $this->ownDraft($request, $draft);
        try {
            $this->drafts->discard($draft);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.index')->with('success', 'Generated questions discarded.');
    }

    private function ownDraft(Request $request, AiPaperDraft $draft): void
    {
        Gate::authorize('create', Paper::class);
        abort_unless($draft->user_id === $request->user()->id || $request->user()->isSuperAdmin(), 404);
    }
}
