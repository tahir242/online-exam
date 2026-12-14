<?php

namespace App\Services\Papers;

use App\Models\DataTransfer;
use App\Models\Paper;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Support\RichText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Paper import: upload → validate → preview → confirm → summary.
 *
 * Policies:
 *  - An import is all-or-nothing: it can only be confirmed when the workbook has no errors.
 *  - Importing into an existing paper (draft only) appends questions. Replacing the existing
 *    questions must be chosen explicitly. Existing questions are never overwritten silently.
 *  - Duplicates (same type and text as a question already in the paper) are reported and skipped
 *    unless the user chooses to import them anyway.
 */
class PaperImportService
{
    public function __construct(private PaperWorkbook $workbook, private PaperService $papers, private AuditLogger $audit) {}

    public function upload(UploadedFile $file, User $by, ?Paper $target): DataTransfer
    {
        if ($target) {
            $this->papers->assertEditable($target);
        }
        $path = $file->storeAs('imports/papers', Str::uuid().'.xlsx', 'local');
        $transfer = DataTransfer::create([
            'user_id' => $by->id, 'direction' => 'import', 'type' => 'paper', 'status' => 'pending',
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'file_path' => $path,
            'options' => ['paper_id' => $target?->id],
        ]);

        try {
            $parsed = $this->workbook->parse(Storage::disk('local')->path($path));
        } catch (Throwable $e) {
            report($e);
            $transfer->update(['status' => 'failed', 'error' => 'The file could not be read. Make sure it is an .xlsx workbook based on the official template.']);

            return $transfer;
        }

        if (! $target) {
            if (($parsed['paper']['code'] ?? '') === '') {
                $parsed['errors'][] = ['sheet' => 'Paper', 'line' => null, 'message' => 'Code is required.'];
            } elseif (Paper::withTrashed()->where('code', $parsed['paper']['code'])->exists()) {
                $parsed['errors'][] = ['sheet' => 'Paper', 'line' => null, 'message' => "A paper with code \"{$parsed['paper']['code']}\" already exists. Open that paper and import into it, or change the code."];
            }
            if (($parsed['paper']['title'] ?? '') === '') {
                $parsed['errors'][] = ['sheet' => 'Paper', 'line' => null, 'message' => 'Title is required.'];
            }
        }

        // Duplicates against the destination paper and within the file
        $existing = $target ? $target->questions()->get(['id', 'type', 'body'])->mapWithKeys(fn ($q) => [self::fingerprint($q->type, $q->body) => true])->all() : [];
        $seen = [];
        foreach ($parsed['questions'] as &$q) {
            $fp = self::fingerprint($q['type'], $q['body']);
            $q['duplicate'] = isset($existing[$fp]) ? 'paper' : (isset($seen[$fp]) ? 'file' : null);
            $seen[$fp] = true;
        }
        unset($q);

        $marks = array_sum(array_map(fn ($q) => (float) $q['marks'], $parsed['questions']));
        $transfer->update([
            'status' => 'previewed',
            'total_rows' => count($parsed['questions']),
            'failed_rows' => count(array_unique(array_filter(array_map(fn ($e) => $e['sheet'] === 'Questions' ? $e['line'] : null, $parsed['errors'])))),
            'summary' => $parsed + ['question_marks' => round($marks, 2)],
        ]);

        return $transfer;
    }

    /**
     * @param  array{mode?: string, duplicates?: string}  $choices
     * @return array{paper: Paper, created_sections: int, imported: int, skipped: int, removed: int}
     */
    public function commit(DataTransfer $transfer, User $by, array $choices): array
    {
        if ($transfer->status !== 'previewed') {
            throw new ExamRuleException('This import has already been processed.');
        }
        $data = $transfer->summary;
        if (! empty($data['errors'])) {
            throw new ExamRuleException('Correct the errors in the workbook and upload it again.');
        }
        $target = ($id = $transfer->options['paper_id'] ?? null) ? Paper::findOrFail($id) : null;
        $mode = $target && ($choices['mode'] ?? 'append') === 'replace' ? 'replace' : 'append';
        $skipDuplicates = ($choices['duplicates'] ?? 'skip') !== 'import';

        $result = DB::transaction(function () use ($data, $target, $mode, $skipDuplicates, $by) {
            if ($target) {
                $this->papers->assertEditable(Paper::whereKey($target->id)->lockForUpdate()->first());
                $paper = $target;
            } else {
                $meta = $data['paper'];
                $paper = $this->papers->create([
                    'code' => mb_substr($meta['code'], 0, 40), 'title' => mb_substr($meta['title'], 0, 255),
                    'description' => $meta['description'] ?? null, 'course_id' => $meta['course_id'] ?? null,
                    'duration_minutes' => (int) ($meta['duration_minutes'] ?? 0) ?: 60,
                    'total_marks' => is_numeric($meta['total_marks'] ?? null) ? (float) $meta['total_marks'] : (float) $data['question_marks'],
                    'questions_per_candidate' => ($meta['questions_per_candidate'] ?? '') !== '' ? (int) $meta['questions_per_candidate'] : null,
                    'shuffle_questions' => (bool) ($meta['shuffle_questions'] ?? false), 'shuffle_options' => (bool) ($meta['shuffle_options'] ?? false),
                    'instructions' => $meta['instructions'] ?? null,
                ], $by);
            }

            $removed = 0;
            if ($mode === 'replace') {
                $removed = $paper->questions()->count();
                $paper->questions()->delete();
            }

            // Sections: reuse by (case-insensitive) title, create the rest
            $sectionIds = $paper->sections()->get()->mapWithKeys(fn ($s) => [mb_strtolower($s->title) => $s->id])->all();
            $createdSections = 0;
            $order = (int) $paper->sections()->max('sort_order');
            foreach ($data['sections'] as $s) {
                $key = mb_strtolower($s['title']);
                if (! isset($sectionIds[$key])) {
                    $sectionIds[$key] = $paper->sections()->create($s + ['sort_order' => ++$order])->id;
                    $createdSections++;
                }
            }

            $next = (int) $paper->questions()->max('sort_order');
            $imported = $skipped = 0;
            $now = now();
            foreach ($data['questions'] as $q) {
                if ($skipDuplicates && $q['duplicate']) {
                    $skipped++;

                    continue;
                }
                $question = Question::create([
                    'paper_id' => $paper->id, 'paper_section_id' => $q['section'] ? $sectionIds[$q['section']] : null,
                    'sort_order' => ++$next, 'type' => $q['type'], 'body' => RichText::clean($q['body']),
                    'marks' => $q['marks'], 'negative_marks' => $q['negative_marks'], 'allow_partial_marks' => $q['allow_partial_marks'],
                    'expected_answer' => $q['expected_answer'], 'model_answer' => RichText::clean($q['model_answer']),
                    'marking_scheme' => RichText::clean($q['marking_scheme']), 'evaluation_criteria' => $q['evaluation_criteria'],
                    'explanation' => RichText::clean($q['explanation']), 'created_by' => $by->id, 'updated_by' => $by->id,
                ]);
                if ($q['options']) {
                    QuestionOption::insert(array_map(fn ($o, $i) => ['question_id' => $question->id, 'body' => RichText::clean($o['body']),
                        'is_correct' => $o['is_correct'], 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now], $q['options'], array_keys($q['options'])));
                }
                $imported++;
            }
            $this->papers->renumber($paper);
            $this->papers->touch($paper, $by);

            return ['paper' => $paper, 'created_sections' => $createdSections, 'imported' => $imported, 'skipped' => $skipped, 'removed' => $removed, 'mode' => $mode];
        });

        $transfer->update([
            'status' => 'completed', 'processed_rows' => $result['imported'], 'completed_at' => now(),
            'options' => array_merge($transfer->options ?? [], ['paper_id' => $result['paper']->id, 'mode' => $result['mode']]),
            'summary' => $transfer->summary + ['result' => array_diff_key($result, ['paper' => 1])],
        ]);
        $this->audit->log('paper.imported', $result['paper'], [], array_diff_key($result, ['paper' => 1]) + ['file' => $transfer->original_name], null, $by->id);

        return $result;
    }

    public static function fingerprint(?string $type, ?string $body): string
    {
        return hash('sha256', $type.'|'.mb_strtolower(preg_replace('/\s+/u', ' ', RichText::toText($body))));
    }
}
