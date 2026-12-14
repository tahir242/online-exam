<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Paper;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Review, approval, archiving, versioning and preview of papers. */
class PaperWorkflowController extends Controller
{
    public function __construct(private PaperService $papers, private AuditLogger $audit) {}

    private function run(callable $fn, string $success): RedirectResponse
    {
        try {
            $result = $fn();
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $result instanceof RedirectResponse ? $result->with('success', $success) : back()->with('success', $success);
    }

    /** Printable preview as a candidate would see it; answer keys only for authorised staff (?keys=1). */
    public function preview(Request $request, Paper $paper): View
    {
        Gate::authorize('view', $paper);
        $canKeys = $request->user()->can('viewAnswerKeys', $paper);
        $showKeys = $canKeys && $request->boolean('keys');
        if ($showKeys) {
            $this->audit->log('paper.keys_viewed', $paper);
        }

        return view('admin.papers.preview', [
            'paper' => $paper->load(['sections', 'course']),
            'groups' => $paper->questions()->with('options')->get()->groupBy(fn ($q) => $q->paper_section_id ?? 0),
            'showKeys' => $showKeys,
            'canKeys' => $canKeys,
        ]);
    }

    public function submit(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('submit', $paper);

        return $this->run(fn () => $this->papers->submit($paper, $request->user()), 'Paper submitted for review. It is locked until a reviewer approves it or returns it to draft.');
    }

    public function approve(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('review', $paper);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:2000']]);

        return $this->run(fn () => $this->papers->approve($paper, $request->user(), $data['comment'] ?? null), 'Paper approved. It is now locked and can be used for examinations.');
    }

    public function returnToDraft(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('review', $paper);
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']], ['comment.required' => 'Tell the author what needs to change.']);

        return $this->run(fn () => $this->papers->returnToDraft($paper, $request->user(), $data['comment']), 'Paper returned to draft with your comments.');
    }

    public function archive(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('manageLifecycle', $paper);

        return $this->run(fn () => $this->papers->archive($paper, $request->user()), 'Paper archived.');
    }

    public function restore(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('manageLifecycle', $paper);

        return $this->run(fn () => $this->papers->restore($paper, $request->user()), 'Paper restored.');
    }

    public function newVersion(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('create', Paper::class);

        return $this->run(fn () => redirect()->route('admin.papers.show', $this->papers->newVersion($paper, $request->user())),
            'A new draft version was created. The previous version is unchanged.');
    }

    public function duplicate(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('create', Paper::class);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('papers', 'code')],
            'title' => ['required', 'string', 'max:255'],
        ], ['code.unique' => 'Another paper already uses this code.']);

        return $this->run(fn () => redirect()->route('admin.papers.show', $this->papers->duplicate($paper, $request->user(), $data['code'], $data['title'])),
            'Paper copied as an independent draft.');
    }
}
