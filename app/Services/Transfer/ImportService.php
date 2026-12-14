<?php

namespace App\Services\Transfer;

use App\Jobs\ProcessImportJob;
use App\Models\DataTransfer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Spreadsheet;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Upload → map columns → validate & preview → process (queued for large files) → failed-rows workbook.
 */
class ImportService
{
    public const IMPORTERS = [
        'users' => UserImporter::class,
        'registrations' => RegistrationImporter::class,
    ];

    /** Files up to this many rows are processed immediately; larger ones go to the queue. */
    public const SYNC_LIMIT = 300;

    public const PREVIEW_ROWS = 100;

    public function __construct(private AuditLogger $audit) {}

    public static function importer(string $type): Importer
    {
        $class = self::IMPORTERS[$type] ?? throw new RuntimeException('Unknown import type.');

        return app($class);
    }

    public function upload(Importer $importer, UploadedFile $file, User $user, array $options): DataTransfer
    {
        $path = $file->storeAs('imports/'.$importer->type(), Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), 'local');
        $transfer = DataTransfer::create([
            'user_id' => $user->id, 'direction' => 'import', 'type' => $importer->type(), 'status' => 'pending',
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'file_path' => $path, 'options' => $options,
        ]);
        $this->analyse($transfer, $importer, null);

        return $transfer;
    }

    /** Auto-map headings to fields by key or alias. */
    public function autoMap(Importer $importer, array $headers): array
    {
        $map = [];
        foreach ($importer->columns() as $field => $col) {
            $candidates = array_map([Spreadsheet::class, 'key'], array_merge([$field, $col['label']], $col['aliases'] ?? []));
            foreach ($candidates as $c) {
                if (in_array($c, $headers, true)) {
                    $map[$field] = $c;
                    break;
                }
            }
        }

        return $map;
    }

    /** Validate every row and store a preview. */
    public function analyse(DataTransfer $transfer, Importer $importer, ?array $mapping): DataTransfer
    {
        try {
            $sheet = Spreadsheet::read(Storage::disk('local')->path($transfer->file_path));
        } catch (Throwable $e) {
            $transfer->update(['status' => 'failed', 'error' => $this->readableError($e)]);

            return $transfer;
        }
        $mapping = $mapping !== null ? array_filter($mapping, fn ($h) => in_array($h, $sheet['headers'], true)) : $this->autoMap($importer, $sheet['headers']);

        $missing = [];
        foreach ($importer->columns() as $field => $col) {
            if (($col['required'] ?? false) && ! isset($mapping[$field])) {
                $missing[] = $col['label'];
            }
        }

        $counts = ['valid' => 0, 'invalid' => 0, 'create' => 0, 'update' => 0, 'skip' => 0];
        $preview = [];
        $errors = [];
        if (! $missing) {
            $options = $transfer->options ?? [];
            $importer->actingAs(User::find($transfer->user_id))->prepare($options);
            $seen = [];
            foreach ($sheet['rows'] as $row) {
                $values = $this->mapRow($row['values'], $mapping);
                $result = $importer->validateRow($values, $options, $seen);
                $result['errors'] ? $counts['invalid']++ : $counts['valid']++;
                if (! $result['errors']) {
                    $counts[$result['action']]++;
                }
                if (count($preview) < self::PREVIEW_ROWS) {
                    $preview[] = ['line' => $row['line'], 'values' => $values, 'errors' => $result['errors'], 'action' => $result['action']];
                }
                if ($result['errors'] && count($errors) < 500) {
                    $errors[] = ['line' => $row['line'], 'errors' => $result['errors']];
                }
            }
        }

        $transfer->update([
            'status' => 'previewed',
            'error' => $missing ? 'Required columns are not mapped: '.implode(', ', $missing).'.' : null,
            'total_rows' => count($sheet['rows']),
            'failed_rows' => $counts['invalid'],
            'summary' => ['headers' => $sheet['headers'], 'mapping' => $mapping, 'counts' => $counts, 'preview' => $preview, 'errors' => $errors, 'missing' => $missing],
        ]);

        return $transfer;
    }

    private function mapRow(array $values, array $mapping): array
    {
        $out = [];
        foreach ($mapping as $field => $header) {
            $out[$field] = trim((string) ($values[$header] ?? ''));
        }

        return $out;
    }

    /** Start processing; small files run now, larger ones on the queue. */
    public function start(DataTransfer $transfer): bool
    {
        $claimed = DataTransfer::whereKey($transfer->id)->where('status', 'previewed')->whereNull('error')
            ->update(['status' => 'processing', 'updated_at' => now()]);
        if (! $claimed) {
            return false;
        }
        if ($transfer->total_rows <= self::SYNC_LIMIT) {
            ProcessImportJob::dispatchSync($transfer->id);
        } else {
            ProcessImportJob::dispatch($transfer->id);
        }

        return true;
    }

    public function process(DataTransfer $transfer): void
    {
        $importer = self::importer($transfer->type);
        $by = User::findOrFail($transfer->user_id);
        $options = $transfer->options ?? [];
        $mapping = $transfer->summary['mapping'] ?? [];

        try {
            $sheet = Spreadsheet::read(Storage::disk('local')->path($transfer->file_path));
            $importer->actingAs($by)->prepare($options);
            $seen = [];
            $counts = ['create' => 0, 'update' => 0, 'skip' => 0, 'failed' => 0];
            $failed = [];
            $processed = 0;
            foreach ($sheet['rows'] as $row) {
                $values = $this->mapRow($row['values'], $mapping);
                $result = $importer->validateRow($values, $options, $seen);
                if ($result['errors']) {
                    $counts['failed']++;
                    $failed[] = [$row['line'], $row['values'], implode(' ', $result['errors'])];
                } elseif ($result['action'] === 'skip' || $result['data'] === null) {
                    $counts['skip']++; // e.g. existing record with "skip existing" chosen
                } else {
                    try {
                        $action = DB::transaction(fn () => $importer->persist($result['data'], $options, $by));
                        $counts[$action]++;
                    } catch (Throwable $e) {
                        report($e);
                        $counts['failed']++;
                        $failed[] = [$row['line'], $row['values'], 'Could not be saved: '.$this->readableError($e)];
                    }
                }
                if (++$processed % 100 === 0) {
                    $transfer->forceFill(['processed_rows' => $processed])->save();
                }
            }

            $resultPath = null;
            if ($failed) {
                $resultPath = 'imports/'.$transfer->type.'/failed-'.$transfer->id.'-'.Str::random(8).'.xlsx';
                $headers = array_merge(['Row'], $sheet['headers'], ['Error']);
                Spreadsheet::write(Storage::disk('local')->path($resultPath), $headers,
                    (function () use ($failed, $sheet) {
                        foreach ($failed as [$line, $values, $error]) {
                            yield array_merge([$line], array_map(fn ($h) => $values[$h] ?? '', $sheet['headers']), [$error]);
                        }
                    })());
            }

            $summary = $transfer->summary;
            $summary['result'] = $counts;
            $transfer->update(['status' => 'completed', 'processed_rows' => $processed, 'failed_rows' => $counts['failed'],
                'result_path' => $resultPath, 'summary' => $summary, 'completed_at' => now()]);
            $this->audit->log('import.'.$transfer->type, $transfer, [], $counts, "Imported {$transfer->original_name}", $by->id);
            $importer->finished($options, $by, $counts);
        } catch (Throwable $e) {
            report($e);
            Log::error('Import failed', ['transfer' => $transfer->id, 'error' => $e->getMessage()]);
            $transfer->update(['status' => 'failed', 'error' => $this->readableError($e)]);
        }
    }

    private function readableError(Throwable $e): string
    {
        if ($e instanceof RuntimeException && ! $e instanceof QueryException) {
            return Str::limit($e->getMessage(), 300);
        }

        return 'Unexpected error ('.class_basename($e).'). Details were written to the application log.';
    }
}
