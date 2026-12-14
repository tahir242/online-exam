<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataTransfer;
use App\Models\Paper;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Services\Papers\PaperImportService;
use App\Services\Papers\PaperWorkbook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel import (template → upload → preview → confirm → summary) and export of papers. */
class PaperTransferController extends Controller
{
    public function __construct(private PaperImportService $imports, private PaperWorkbook $workbook, private AuditLogger $audit) {}

    public function template(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->can('papers.import'), 403);
        $path = storage_path('app/private/tmp/'.Str::uuid().'.xlsx');

        return response()->download($this->workbook->template($path), 'paper-import-template.xlsx')->deleteFileAfterSend();
    }

    public function create(Request $request): View
    {
        $target = $request->integer('paper') ? Paper::findOrFail($request->integer('paper')) : null;
        Gate::authorize('import', [Paper::class, $target]);

        return view('admin.papers.import', [
            'target' => $target,
            'recent' => DataTransfer::where('user_id', $request->user()->id)->where('type', 'paper')->latest()->limit(5)->get(),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream'],
            'paper_id' => ['nullable', 'integer', 'exists:papers,id'],
        ], ['file.mimes' => 'Upload an Excel workbook (.xlsx) based on the official template.']);
        $target = $request->integer('paper_id') ? Paper::findOrFail($request->integer('paper_id')) : null;
        Gate::authorize('import', [Paper::class, $target]);
        try {
            $transfer = $this->imports->upload($request->file('file'), $request->user(), $target);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($transfer->status === 'failed') {
            return back()->with('error', $transfer->error);
        }

        return redirect()->route('admin.papers.import.preview', $transfer);
    }

    private function ownTransfer(Request $request, DataTransfer $transfer): void
    {
        abort_unless($transfer->type === 'paper' && ($transfer->user_id === $request->user()->id || $request->user()->isSuperAdmin()), 404);
    }

    public function preview(Request $request, DataTransfer $transfer): View
    {
        $this->ownTransfer($request, $transfer);
        $target = ($id = $transfer->options['paper_id'] ?? null) ? Paper::withTrashed()->find($id) : null;

        return view('admin.papers.import-preview', [
            'transfer' => $transfer,
            'data' => $transfer->summary ?? [],
            'target' => $target,
            'existingCount' => $target && $transfer->status === 'previewed' ? $target->questions()->count() : 0,
        ]);
    }

    public function process(Request $request, DataTransfer $transfer): RedirectResponse
    {
        $this->ownTransfer($request, $transfer);
        $choices = $request->validate([
            'mode' => ['nullable', 'in:append,replace'],
            'duplicates' => ['nullable', 'in:skip,import'],
            'confirm_replace' => ['required_if:mode,replace', 'accepted_if:mode,replace'],
        ], ['confirm_replace.required_if' => 'Tick the box to confirm that the existing questions will be replaced.',
            'confirm_replace.accepted_if' => 'Tick the box to confirm that the existing questions will be replaced.']);
        Gate::authorize('import', [Paper::class, ($id = $transfer->options['paper_id'] ?? null) ? Paper::find($id) : null]);
        try {
            $result = $this->imports->commit($transfer, $request->user(), $choices);
        } catch (ExamRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.papers.import.preview', $transfer)
            ->with('success', "Import complete: {$result['imported']} question(s) imported into {$result['paper']->code}.");
    }

    public function export(Request $request, Paper $paper, string $variant): BinaryFileResponse
    {
        Gate::authorize('export', $paper);
        if (in_array($variant, ['complete', 'answer_key'], true)) {
            Gate::authorize('viewAnswerKeys', $paper);
        }
        $this->audit->log('paper.exported', $paper, [], ['variant' => $variant]);
        $path = storage_path('app/private/tmp/'.Str::uuid().'.xlsx');
        $name = Str::slug($paper->code).'-v'.$paper->version.'-'.str_replace('_', '-', $variant).'.xlsx';

        return response()->download($this->workbook->export($paper, $variant, $path), $name)->deleteFileAfterSend();
    }
}
