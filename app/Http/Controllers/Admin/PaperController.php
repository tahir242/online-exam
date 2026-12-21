<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaperRequest;
use App\Models\Course;
use App\Models\Paper;
use App\Services\Ai\AiManager;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperService;
use App\Services\Papers\PaperValidator;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Paper Management: list, create, details page and paper settings. */
class PaperController extends Controller
{
    public function __construct(private PaperService $papers, private PaperValidator $validator, private AiManager $ai) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Paper::class);
        $status = $request->input('status');

        $papers = Paper::query()
            ->with(['course:id,code,name', 'updater:id,name'])
            ->withCount(['questions', 'exams'])
            ->withSum('questions', 'marks')
            ->search($request->input('q'))
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', Paper::STATUS_ARCHIVED))
            ->when($request->integer('course'), fn ($q, $c) => $q->where('course_id', $c))
            ->orderByDesc('updated_at')
            ->paginate((int) app(SettingsService::class)->get('general.pagination', 25))->withQueryString();

        return view('admin.papers.index', [
            'aiGeneration' => $this->ai->available(AiManager::GENERATION),
            'papers' => $papers,
            'counts' => Paper::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'courses' => Course::orderBy('code')->get(['id', 'code', 'name'])->mapWithKeys(fn ($c) => [$c->id => $c->label()]),
        ]);
    }

    private function courses(?int $current = null)
    {
        return Course::where('is_active', true)->orWhere('id', $current)->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->label()]);
    }

    public function create(): View
    {
        Gate::authorize('create', Paper::class);

        return view('admin.papers.form', [
            'paper' => new Paper(['duration_minutes' => app(SettingsService::class)->get('exam.default_duration_minutes', 60),
                'shuffle_questions' => false, 'shuffle_options' => false]),
            'courses' => $this->courses(),
        ]);
    }

    public function store(PaperRequest $request): RedirectResponse
    {
        $paper = $this->papers->create($request->paperData(), $request->user());

        return redirect()->route('admin.papers.show', $paper)
            ->with('success', 'Paper created. Next step: add questions.');
    }

    public function show(Request $request, Paper $paper): View
    {
        Gate::authorize('view', $paper);
        $paper->load(['sections', 'course', 'creator:id,name', 'updater:id,name', 'submitter:id,name', 'approver:id,name', 'parent:id,code,version',
            'exams' => fn ($q) => $q->latest('starts_at')->limit(10)]);
        $questions = $paper->questions()->with('options')->get();

        return view('admin.papers.show', [
            'aiGeneration' => $this->ai->available(AiManager::GENERATION),
            'paper' => $paper,
            'stats' => $this->papers->statistics($paper, $questions),
            'problems' => $paper->status === Paper::STATUS_ARCHIVED ? [] : $this->validator->problems($paper, $questions),
            'editable' => $request->user()->can('update', $paper),
            'versions' => Paper::where('code', $paper->code)->orderByDesc('version')->get(['id', 'code', 'version', 'status', 'updated_at']),
        ]);
    }

    public function edit(Request $request, Paper $paper): View|RedirectResponse
    {
        if (! $request->user()->can('update', $paper)) {
            return redirect()->route('admin.papers.show', $paper)->with('warning', 'This paper is locked. Create a new version to make changes.');
        }

        return view('admin.papers.form', ['paper' => $paper, 'courses' => $this->courses($paper->course_id)]);
    }

    public function update(PaperRequest $request, Paper $paper): RedirectResponse
    {
        try {
            $this->papers->update($paper, $request->paperData(), $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.show', $paper)->with('success', 'Paper details saved.');
    }

    public function destroy(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('delete', $paper);
        try {
            $this->papers->delete($paper, $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.index')->with('success', 'Paper deleted.');
    }
}
