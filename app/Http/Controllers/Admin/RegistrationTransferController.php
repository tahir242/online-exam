<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesImport;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RegistrationTransferController extends Controller
{
    use HandlesImport;

    protected function importType(): string
    {
        return 'registrations';
    }

    protected function importRoute(): string
    {
        return 'admin.registrations.import';
    }

    protected function importFormData(Request $request): array
    {
        return [
            'exams' => Exam::whereIn('status', ['draft', 'scheduled'])->where('ends_at', '>', now()->subDays(1))->orderBy('starts_at')->get()
                ->mapWithKeys(fn ($e) => [$e->id => $e->title.' ('.$e->code.', '.Format::dateTime($e->starts_at).')'])->all(),
            'selectedExam' => $request->integer('exam') ?: null,
        ];
    }

    protected function authorizeImportOptions(Request $request, array $options): void
    {
        $exam = Exam::findOrFail($options['exam_id']);
        Gate::authorize('manageRegistrations', $exam);
        abort_if(in_array($exam->status, ['cancelled', 'archived'], true), 422, 'Registrations cannot be imported for a cancelled examination.');
    }
}
