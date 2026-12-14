<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\DataTransfer;
use App\Models\Exam;
use App\Models\StudentGroup;
use App\Services\AuditLogger;
use App\Services\Reports\ReportService;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public const SCREEN_ROWS = 500;

    public function __construct(private ReportService $reports) {}

    public function index(): View
    {
        return view('reports.index', ['reports' => ReportService::REPORTS]);
    }

    private function filters(Request $request, string $report): array
    {
        abort_unless(isset(ReportService::REPORTS[$report]), 404);
        $allowed = ReportService::REPORTS[$report][2];
        $f = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'course' => ['nullable', 'integer', 'exists:courses,id'], 'group' => ['nullable', 'integer', 'exists:student_groups,id'],
            'exam' => [in_array('exam', $allowed, true) ? 'nullable' : 'prohibited', 'integer', 'exists:exams,id'],
        ]);

        return array_intersect_key($f, array_flip($allowed));
    }

    public function show(Request $request, string $report): View
    {
        $f = $this->filters($request, $report);
        $needsExam = in_array('exam', ReportService::REPORTS[$report][2], true);
        $data = ! $needsExam || ! empty($f['exam']) ? $this->reports->build($report, $f) : null;
        $rows = [];
        if ($data) {
            foreach ($data['rows'] as $row) {
                $rows[] = $row;
                if (count($rows) >= self::SCREEN_ROWS) {
                    break;
                }
            }
        }

        return view('reports.show', [
            'report' => $report, 'meta' => ReportService::REPORTS[$report], 'filters' => $f, 'data' => $data, 'rows' => $rows,
            'exams' => $needsExam ? Exam::where('status', '!=', 'draft')->whereHas('attempts')->orderByDesc('starts_at')->get()->mapWithKeys(fn ($e) => [$e->id => $e->title.' ('.$e->code.')']) : collect(),
            'courses' => Course::orderBy('name')->pluck('name', 'id'),
            'groups' => StudentGroup::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function export(Request $request, string $report, AuditLogger $audit): Response
    {
        $f = $this->filters($request, $report);
        $data = $this->reports->build($report, $f);
        $audit->log('report.exported', null, [], ['report' => $report, 'filters' => $f, 'rows' => $data['count']]);
        $name = $report.'-'.now()->format('Ymd-His').'.xlsx';

        // Keep a copy for later download from the report page (stored privately per user).
        $path = 'reports/'.$request->user()->id.'/'.$name;
        Spreadsheet::write(Storage::disk('local')->path($path), $data['columns'], $data['rows']);
        DataTransfer::create(['user_id' => $request->user()->id, 'direction' => 'export', 'type' => 'report:'.$report, 'status' => 'completed',
            'original_name' => $name, 'result_path' => $path, 'options' => $f, 'total_rows' => $data['count'], 'processed_rows' => $data['count'], 'completed_at' => now()]);

        return Storage::disk('local')->download($path, $name);
    }

    public function download(Request $request, DataTransfer $transfer): Response
    {
        abort_unless($transfer->direction === 'export' && ($transfer->user_id === $request->user()->id || $request->user()->isSuperAdmin()), 403);
        abort_unless($transfer->result_path && Storage::disk('local')->exists($transfer->result_path), 404);

        return Storage::disk('local')->download($transfer->result_path, $transfer->original_name);
    }
}
