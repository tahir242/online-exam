<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\DataTransfer;
use App\Services\Transfer\Importer;
use App\Services\Transfer\ImportService;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Shared Excel import flow: template → upload → column mapping & validation preview → process.
 * Controllers provide the import type, route prefix and the options form.
 */
trait HandlesImport
{
    abstract protected function importType(): string;

    abstract protected function importRoute(): string;

    /** Extra data for the upload form (option lists etc.). */
    protected function importFormData(Request $request): array
    {
        return [];
    }

    protected function importer(): Importer
    {
        return ImportService::importer($this->importType());
    }

    public function create(Request $request): View
    {
        $importer = $this->importer();

        return view('transfers.import', [
            'importer' => $importer,
            'route' => $this->importRoute(),
            'optionsView' => 'transfers.options.'.$importer->type(),
            'recent' => DataTransfer::where('direction', 'import')->where('type', $importer->type())
                ->where('user_id', $request->user()->id)->latest()->take(10)->get(),
            'syncLimit' => ImportService::SYNC_LIMIT,
        ] + $this->importFormData($request));
    }

    public function template(): BinaryFileResponse
    {
        $importer = $this->importer();
        $cols = $importer->columns();

        return Spreadsheet::download($importer->type().'-import-template.xlsx',
            array_map(fn ($c) => $c['label'], array_values($cols)),
            array_merge($importer->exampleRows(), [array_map(fn ($c) => ($c['required'] ?? false ? 'Required. ' : '').($c['help'] ?? ''), array_values($cols))]),
            array_map(fn ($c) => max(14, min(45, mb_strlen($c['label']) + 6)), array_values($cols)));
    }

    public function upload(Request $request, ImportService $imports): RedirectResponse
    {
        $importer = $this->importer();
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt'],
        ] + collect($importer->optionRules())->mapWithKeys(fn ($r, $k) => ["options.$k" => $r])->all(), [
            'file.mimes' => 'Upload an Excel workbook (.xlsx) or CSV file.',
        ]);
        $this->authorizeImportOptions($request, $data['options'] ?? []);
        $transfer = $imports->upload($importer, $request->file('file'), $request->user(), $data['options'] ?? []);

        return redirect()->route($this->importRoute().'.preview', $transfer);
    }

    /** Hook for controllers to authorise option values (e.g. target exam or paper). */
    protected function authorizeImportOptions(Request $request, array $options): void {}

    private function ownTransfer(Request $request, DataTransfer $transfer): void
    {
        abort_unless($transfer->direction === 'import' && $transfer->type === $this->importType(), 404);
        abort_unless($transfer->user_id === $request->user()->id || $request->user()->isSuperAdmin(), 403);
    }

    public function preview(Request $request, DataTransfer $transfer): View
    {
        $this->ownTransfer($request, $transfer);

        return view('transfers.preview', [
            'transfer' => $transfer,
            'importer' => $this->importer(),
            'route' => $this->importRoute(),
        ]);
    }

    public function process(Request $request, DataTransfer $transfer, ImportService $imports): RedirectResponse
    {
        $this->ownTransfer($request, $transfer);
        $headers = $transfer->summary['headers'] ?? [];
        $data = $request->validate([
            'action' => ['required', 'in:remap,import'],
            'mapping' => ['array'],
            'mapping.*' => ['nullable', 'string', Rule::in($headers)],
        ]);

        if ($data['action'] === 'remap') {
            abort_unless($transfer->status === 'previewed', 409);
            $mapping = array_filter($data['mapping'] ?? []);
            $imports->analyse($transfer, $this->importer(), array_intersect_key($mapping, $this->importer()->columns()));

            return redirect()->route($this->importRoute().'.preview', $transfer)->with('success', 'Columns re-mapped and rows validated again.');
        }

        if (! $imports->start($transfer)) {
            return back()->with('error', 'This import cannot be processed (already processed, or required columns are missing).');
        }
        $transfer->refresh();
        $msg = $transfer->status === 'completed'
            ? 'Import finished.'
            : 'The import is being processed in the background. This page updates automatically.';

        return redirect()->route($this->importRoute().'.preview', $transfer)->with('success', $msg);
    }
}
