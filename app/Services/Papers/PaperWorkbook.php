<?php

namespace App\Services\Papers;

use App\Models\Course;
use App\Models\Paper;
use App\Models\Question;
use App\Support\RichText;
use App\Support\Spreadsheet;
use Illuminate\Support\Str;

/**
 * The official paper workbook (.xlsx) used for both import and export.
 *
 * Sheets:  Paper (Field | Value)  ·  Sections  ·  Questions  ·  Guide (template only)
 * Documented in docs/paper-workbook.md. Keep the column list in sync with that document.
 */
class PaperWorkbook
{
    public const PAPER_FIELDS = [
        'code' => 'Code', 'title' => 'Title', 'description' => 'Description', 'course_code' => 'Course code',
        'duration_minutes' => 'Duration (minutes)', 'total_marks' => 'Total marks',
        'questions_per_candidate' => 'Questions per candidate', 'shuffle_questions' => 'Shuffle questions',
        'shuffle_options' => 'Shuffle options', 'instructions' => 'Instructions',
    ];

    public const SECTION_HEADERS = ['Section', 'Instructions', 'Total marks', 'Pick count'];

    /** @return list<string> */
    public static function questionHeaders(bool $withKeys = true): array
    {
        $h = ['No', 'Section', 'Type', 'Question', 'Marks', 'Negative marks'];
        foreach (Question::LETTERS as $l) {
            $h[] = 'Option '.$l;
        }
        if ($withKeys) {
            $h = array_merge($h, ['Correct', 'Expected answer', 'Model answer', 'Marking scheme', 'Evaluation criteria', 'Partial marks', 'Explanation']);
        }

        return $h;
    }

    public const TYPE_ALIASES = [
        'mcq' => Question::TYPE_MCQ_SINGLE, 'mcq_single' => Question::TYPE_MCQ_SINGLE, 'single' => Question::TYPE_MCQ_SINGLE,
        'mcq_multiple' => Question::TYPE_MCQ_MULTIPLE, 'mcq_multi' => Question::TYPE_MCQ_MULTIPLE, 'multiple' => Question::TYPE_MCQ_MULTIPLE, 'mcq_m' => Question::TYPE_MCQ_MULTIPLE,
        'short' => Question::TYPE_SHORT, 'short_question' => Question::TYPE_SHORT, 'saq' => Question::TYPE_SHORT,
        'long' => Question::TYPE_LONG, 'long_question' => Question::TYPE_LONG, 'essay' => Question::TYPE_LONG, 'laq' => Question::TYPE_LONG,
    ];

    // ------------------------------------------------------------------ writing

    public function template(string $path): string
    {
        $paper = [
            ['Code', 'PHARM-101-MID'], ['Title', 'Pharmacology – Mid-term examination'], ['Description', 'Optional description'],
            ['Course code', ''], ['Duration (minutes)', 90], ['Total marks', 20], ['Questions per candidate', ''],
            ['Shuffle questions', 'No'], ['Shuffle options', 'No'], ['Instructions', 'Answer all questions.'],
        ];
        $questions = [
            $this->row(1, 'Part A – MCQ', 'mcq', 'Which organ primarily metabolises most drugs?', 2, 0.5,
                ['Kidney', 'Liver', 'Lung', 'Heart'], 'B', '', '', '', '', 'No', 'The liver is the main site of drug metabolism.'),
            $this->row(2, 'Part A – MCQ', 'mcq_multiple', 'Which of the following are beta-blockers? (select all)', 2, 0,
                ['Propranolol', 'Amlodipine', 'Atenolol', 'Lisinopril'], 'A,C', '', '', '', '', 'No', ''),
            $this->row(3, 'Part B – Written', 'short', 'Define bioavailability.', 4, 0, [], '',
                'The fraction of an administered dose that reaches the systemic circulation unchanged.', '', '2 marks for definition, 2 for an example.', 'Accept equivalent wording.', 'Yes', ''),
            $this->row(4, 'Part B – Written', 'long', 'Discuss the mechanism of action of aspirin.', 12, 0, [], '',
                '', 'Irreversible COX-1/COX-2 inhibition …', 'Mechanism 6, clinical uses 3, adverse effects 3.', 'Structure and accuracy.', 'Yes', ''),
        ];

        return Spreadsheet::writeWorkbook($path, [
            'Paper' => ['headers' => ['Field', 'Value'], 'rows' => $paper, 'widths' => [28, 70]],
            'Sections' => ['headers' => self::SECTION_HEADERS, 'rows' => [
                ['Part A – MCQ', 'Choose the best answer.', 4, ''], ['Part B – Written', 'Answer in your own words.', 16, ''],
            ], 'widths' => [28, 50, 14, 12]],
            'Questions' => ['headers' => self::questionHeaders(), 'rows' => $questions, 'widths' => $this->questionWidths(), 'wrap' => true],
            'Guide' => ['headers' => ['Column', 'How to fill it'], 'rows' => $this->guide(), 'widths' => [24, 110], 'wrap' => true],
        ]);
    }

    private function row(int $no, string $section, string $type, string $q, $marks, $neg, array $opts, string $correct,
        string $expected, string $model, string $scheme, string $criteria, string $partial, string $explanation): array
    {
        $r = [$no, $section, $type, $q, $marks, $neg];
        foreach (Question::LETTERS as $i => $l) {
            $r[] = $opts[$i] ?? '';
        }

        return array_merge($r, [$correct, $expected, $model, $scheme, $criteria, $partial, $explanation]);
    }

    private function questionWidths(bool $withKeys = true): array
    {
        $w = [6, 20, 13, 60, 8, 10];
        foreach (Question::LETTERS as $_) {
            $w[] = 24;
        }

        return $withKeys ? array_merge($w, [10, 40, 40, 40, 30, 10, 40]) : $w;
    }

    private function guide(): array
    {
        return [
            ['Paper sheet', 'Code and Title are required for a new paper. Total marks must equal the marks of all questions (taking pick counts into account). Course code must match an existing course (optional).'],
            ['Sections sheet', 'Optional. One row per section in display order. Total marks (optional) is checked against the section questions. Pick count delivers a random subset of that many questions per candidate.'],
            ['No', 'Question order. Rows are imported in this order.'],
            ['Section', 'Name of a section from the Sections sheet (or empty).'],
            ['Type', 'mcq (single answer), mcq_multiple, short or long.'],
            ['Question', 'Question text. Plain text or simple HTML (<b>, <i>, <sub>, <sup>, <table>…). Formulas: \\( E = mc^2 \\).'],
            ['Marks / Negative marks', 'Marks for a correct answer; marks deducted for a wrong MCQ answer (0 for none).'],
            ['Option A – J', 'MCQ options. At least two. Leave unused options empty.'],
            ['Correct', 'MCQ only: the correct letter (B) or letters for multiple answers (A,C).'],
            ['Expected / Model answer, Marking scheme', 'Short and long questions need at least one of these as the answer key.'],
            ['Evaluation criteria', 'Guidance for examiners.'],
            ['Partial marks', 'Yes/No – whether examiners may award part of the marks (short/long questions).'],
            ['Explanation', 'Optional explanation shown to staff (and to students after publication if answer review is enabled).'],
        ];
    }

    /**
     * Export a paper. Variants:
     *  complete   – re-importable workbook with metadata, sections, questions and answer keys
     *  questions  – questions and options only (no answer keys)
     *  answer_key – answer key per question
     *  marks      – marks breakdown by question, section and type
     */
    public function export(Paper $paper, string $variant, string $path): string
    {
        $paper->loadMissing(['sections', 'course']);
        $questions = $paper->questions()->with(['options', 'section'])->get();
        $sheets = [];
        $cell = fn (?string $html) => $variant === 'complete' ? $this->cellFromHtml($html) : RichText::toText($html);

        if (in_array($variant, ['complete', 'questions'], true)) {
            $sheets['Paper'] = ['headers' => ['Field', 'Value'], 'widths' => [28, 70], 'rows' => [
                ['Code', $paper->code], ['Title', $paper->title], ['Description', $paper->description],
                ['Course code', $paper->course?->code], ['Duration (minutes)', $paper->duration_minutes],
                ['Total marks', (float) $paper->total_marks], ['Questions per candidate', $paper->questions_per_candidate],
                ['Shuffle questions', $paper->shuffle_questions ? 'Yes' : 'No'], ['Shuffle options', $paper->shuffle_options ? 'Yes' : 'No'],
                ['Instructions', $cell($paper->instructions)], ['Version', $paper->version], ['Status', Paper::STATUSES[$paper->status] ?? $paper->status],
            ]];
            $sheets['Sections'] = ['headers' => self::SECTION_HEADERS, 'widths' => [28, 50, 14, 12],
                'rows' => $paper->sections->map(fn ($s) => [$s->title, $s->instructions, $s->total_marks !== null ? (float) $s->total_marks : '', $s->pick_count ?? ''])->all()];
            $withKeys = $variant === 'complete';
            $sheets['Questions'] = ['headers' => self::questionHeaders($withKeys), 'widths' => $this->questionWidths($withKeys), 'wrap' => true,
                'rows' => $questions->values()->map(function ($q, $i) use ($withKeys, $cell) {
                    $r = [$i + 1, $q->section?->title, $q->type, $cell($q->body), (float) $q->marks, (float) $q->negative_marks];
                    foreach (Question::LETTERS as $j => $_) {
                        $r[] = isset($q->options[$j]) ? $cell($q->options[$j]->body) : '';
                    }
                    if ($withKeys) {
                        $r = array_merge($r, [$q->isObjective() ? str_replace(' ', '', $q->correctLetters()) : '', $q->expected_answer,
                            $cell($q->model_answer), $cell($q->marking_scheme), $q->evaluation_criteria,
                            $q->isObjective() ? '' : ($q->allow_partial_marks ? 'Yes' : 'No'), $cell($q->explanation)]);
                    }

                    return $r;
                })->all()];
        }

        if ($variant === 'answer_key') {
            $sheets['Answer key'] = ['headers' => ['No', 'Section', 'Type', 'Question', 'Marks', 'Correct option(s)', 'Expected / model answer', 'Marking scheme'],
                'widths' => [6, 20, 14, 50, 8, 16, 60, 50], 'wrap' => true,
                'rows' => $questions->values()->map(fn ($q, $i) => [$i + 1, $q->section?->title, Question::SHORT_TYPES[$q->type] ?? $q->type,
                    Str::limit(RichText::toText($q->body), 200), (float) $q->marks, $q->isObjective() ? $q->correctLetters() : '',
                    $q->isObjective() ? '' : trim($q->expected_answer."\n".RichText::toText($q->model_answer)), RichText::toText($q->marking_scheme)])->all()];
        }

        if ($variant === 'marks') {
            $sheets['Questions'] = ['headers' => ['No', 'Section', 'Type', 'Question', 'Marks', 'Negative marks'], 'widths' => [6, 24, 16, 70, 10, 14],
                'rows' => $questions->values()->map(fn ($q, $i) => [$i + 1, $q->section?->title, Question::TYPES[$q->type] ?? $q->type,
                    Str::limit(RichText::toText($q->body), 120), (float) $q->marks, (float) $q->negative_marks])->all()];
            $stats = app(PaperService::class)->statistics($paper, $questions);
            $sheets['By section'] = ['headers' => ['Section', 'Questions', 'Marks', 'Declared total', 'Pick count'], 'widths' => [30, 12, 12, 16, 12],
                'rows' => array_map(fn ($s) => [$s['title'], $s['count'], $s['marks'], $s['declared'] !== null ? (float) $s['declared'] : '', $s['pick'] ?? ''], $stats['by_section'])];
            $sheets['By type'] = ['headers' => ['Type', 'Questions', 'Marks'], 'widths' => [30, 12, 12],
                'rows' => array_values(array_map(fn ($t) => [$t['label'], $t['count'], $t['marks']], $stats['by_type']))];
            $sheets['Summary'] = ['headers' => ['Item', 'Value'], 'widths' => [30, 40], 'rows' => [
                ['Paper', $paper->code.' v'.$paper->version.' – '.$paper->title], ['Questions', $stats['count']],
                ['Declared total marks', (float) $paper->total_marks], ['Obtainable marks', $stats['obtainable']],
            ]];
        }

        return Spreadsheet::writeWorkbook($path, $sheets);
    }

    /** Keep HTML when the content has formatting beyond paragraphs, otherwise plain text. */
    private function cellFromHtml(?string $html): string
    {
        if ($html === null) {
            return '';
        }
        $simple = preg_replace('#</?p>|<br\s*/?>#i', '', $html);

        return $simple === strip_tags($simple) ? RichText::toText($html) : $html;
    }

    // ------------------------------------------------------------------ reading

    /**
     * Parse and validate a workbook. Nothing is written to the database.
     *
     * @return array{paper: array, sections: list<array>, questions: list<array>, errors: list<array{sheet: string, line: ?int, message: string}>}
     */
    public function parse(string $path): array
    {
        $book = Spreadsheet::readWorkbook($path);
        $errors = [];
        $error = function (string $sheet, ?int $line, string $msg) use (&$errors) {
            $errors[] = ['sheet' => $sheet, 'line' => $line, 'message' => $msg];
        };
        if (! isset($book['questions'])) {
            $error('Workbook', null, 'The workbook has no "Questions" sheet. Download the official template and fill it in.');

            return ['paper' => [], 'sections' => [], 'questions' => [], 'errors' => $errors];
        }

        // Paper metadata (Field | Value)
        $paper = [];
        $labels = array_flip(array_map([Spreadsheet::class, 'key'], self::PAPER_FIELDS));
        foreach (array_slice($book['paper'] ?? [], 1) as $r) {
            $field = $labels[Spreadsheet::key($r['cells'][0] ?? '')] ?? null;
            if ($field) {
                $paper[$field] = trim((string) ($r['cells'][1] ?? ''));
            }
        }
        foreach (['duration_minutes', 'questions_per_candidate'] as $f) {
            if (($paper[$f] ?? '') !== '' && (! ctype_digit($paper[$f]) || (int) $paper[$f] < 1)) {
                $error('Paper', null, self::PAPER_FIELDS[$f].' must be a whole number.');
            }
        }
        if (($paper['total_marks'] ?? '') !== '' && ! is_numeric($paper['total_marks'])) {
            $error('Paper', null, 'Total marks must be a number.');
        }
        if (($paper['course_code'] ?? '') !== '') {
            $course = Course::where('code', $paper['course_code'])->first();
            $course ? $paper['course_id'] = $course->id : $error('Paper', null, "Course code \"{$paper['course_code']}\" does not exist.");
        }
        foreach (['shuffle_questions', 'shuffle_options'] as $f) {
            $paper[$f] = Spreadsheet::bool($paper[$f] ?? '');
        }

        // Sections
        $sections = [];
        foreach (array_slice($book['sections'] ?? [], 1) as $r) {
            [$title, $instr, $total, $pick] = array_pad($r['cells'], 4, '');
            if ($title === '') {
                continue;
            }
            if (isset($sections[mb_strtolower($title)])) {
                $error('Sections', $r['line'], "Section \"{$title}\" is listed twice.");

                continue;
            }
            if ($total !== '' && ! is_numeric($total)) {
                $error('Sections', $r['line'], 'Total marks must be a number.');
            }
            if ($pick !== '' && (! ctype_digit($pick) || (int) $pick < 1)) {
                $error('Sections', $r['line'], 'Pick count must be a whole number.');
            }
            $sections[mb_strtolower($title)] = ['title' => mb_substr($title, 0, 255), 'instructions' => $instr ?: null,
                'total_marks' => is_numeric($total) ? (float) $total : null, 'pick_count' => ctype_digit($pick) ? (int) $pick : null];
        }

        // Questions
        $rows = $book['questions'];
        $header = array_map([Spreadsheet::class, 'key'], $rows[0]['cells'] ?? []);
        $col = array_flip($header);
        foreach (['type', 'question', 'marks'] as $required) {
            if (! isset($col[$required])) {
                $error('Questions', 1, 'Missing column "'.Str::headline($required).'".');
            }
        }
        $questions = [];
        if (! array_filter($errors, fn ($e) => $e['sheet'] === 'Questions')) {
            foreach (array_slice($rows, 1) as $r) {
                $get = fn (string $k) => trim((string) ($r['cells'][$col[$k] ?? -1] ?? ''));
                $line = $r['line'];
                $rowErrors = [];
                $typeRaw = Spreadsheet::key($get('type'));
                $type = self::TYPE_ALIASES[$typeRaw] ?? null;
                if (! $type) {
                    $rowErrors[] = 'Type "'.$get('type').'" is not one of mcq, mcq_multiple, short, long.';
                }
                $body = RichText::clean($get('question'));
                if (! $body) {
                    $rowErrors[] = 'Question text is empty.';
                }
                $marks = $get('marks');
                if (! is_numeric($marks) || (float) $marks <= 0) {
                    $rowErrors[] = 'Marks must be a number greater than zero.';
                }
                $neg = $get('negative_marks') ?: '0';
                if (! is_numeric($neg) || (float) $neg < 0) {
                    $rowErrors[] = 'Negative marks must be zero or a positive number.';
                }
                $section = $get('section');
                if ($section !== '' && ! isset($sections[mb_strtolower($section)])) {
                    // Sections used only in the Questions sheet are created automatically.
                    $sections[mb_strtolower($section)] = ['title' => mb_substr($section, 0, 255), 'instructions' => null, 'total_marks' => null, 'pick_count' => null];
                }
                $options = [];
                if ($type && Question::isObjectiveType($type)) {
                    $correct = array_filter(array_map(fn ($c) => strtoupper(trim($c)), preg_split('/[,;\s]+/', $get('correct'))));
                    foreach (Question::LETTERS as $i => $l) {
                        $text = $get('option_'.strtolower($l));
                        if ($text !== '') {
                            $options[] = ['body' => RichText::clean($text), 'is_correct' => in_array($l, $correct, true), 'letter' => $l];
                        }
                    }
                    $unknown = array_diff($correct, array_column($options, 'letter'));
                    if ($unknown) {
                        $rowErrors[] = 'Correct answer "'.implode(',', $unknown).'" does not match a filled option.';
                    } elseif ($error2 = QuestionService::optionError($type, $options)) {
                        $rowErrors[] = $error2;
                    }
                } elseif ($type && $get('expected_answer').$get('model_answer').$get('marking_scheme') === '') {
                    $rowErrors[] = 'Short and long questions need an expected answer, model answer or marking scheme.';
                }
                foreach ($rowErrors as $m) {
                    $error('Questions', $line, $m);
                }
                $questions[] = [
                    'line' => $line,
                    'no' => is_numeric($get('no')) ? (float) $get('no') : null,
                    'valid' => ! $rowErrors,
                    'section' => $section !== '' ? mb_strtolower($section) : null,
                    'type' => $type,
                    'body' => $body,
                    'marks' => is_numeric($marks) ? round((float) $marks, 2) : null,
                    'negative_marks' => $type && Question::isObjectiveType($type) && is_numeric($neg) ? round((float) $neg, 2) : 0,
                    'options' => array_map(fn ($o) => ['body' => $o['body'], 'is_correct' => $o['is_correct']], $options),
                    'expected_answer' => $get('expected_answer') ?: null,
                    'model_answer' => RichText::clean($get('model_answer')),
                    'marking_scheme' => RichText::clean($get('marking_scheme')),
                    'evaluation_criteria' => $get('evaluation_criteria') ?: null,
                    'allow_partial_marks' => Spreadsheet::bool($get('partial_marks'), true),
                    'explanation' => RichText::clean($get('explanation')),
                ];
            }
            if (! $questions) {
                $error('Questions', null, 'The Questions sheet has no question rows.');
            }
            // Keep the order given in the "No" column when present.
            usort($questions, fn ($a, $b) => [$a['no'] ?? PHP_INT_MAX, $a['line']] <=> [$b['no'] ?? PHP_INT_MAX, $b['line']]);
        }

        return ['paper' => $paper, 'sections' => array_values($sections), 'questions' => $questions, 'errors' => $errors];
    }
}
