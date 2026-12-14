<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Paper;
use App\Models\PaperSection;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaperSectionController extends Controller
{
    public function __construct(private PaperService $papers) {}

    private function data(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'total_marks' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'pick_count' => ['nullable', 'integer', 'min:1', 'max:5000'],
        ]);
    }

    public function store(Request $request, Paper $paper): RedirectResponse
    {
        Gate::authorize('update', $paper);
        try {
            $this->papers->saveSection($paper, null, $this->data($request), $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Section added.');
    }

    public function update(Request $request, Paper $paper, PaperSection $section): RedirectResponse
    {
        Gate::authorize('update', $paper);
        try {
            $this->papers->saveSection($paper, $section, $this->data($request), $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Section saved.');
    }

    public function destroy(Request $request, Paper $paper, PaperSection $section): RedirectResponse
    {
        Gate::authorize('update', $paper);
        try {
            $this->papers->deleteSection($paper, $section, $request->user());
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Section removed. Its questions were kept without a section.');
    }
}
