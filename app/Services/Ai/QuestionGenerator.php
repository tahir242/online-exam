<?php

namespace App\Services\Ai;

use App\Models\AiPaperDraft;
use App\Models\Question;
use App\Services\Papers\PaperImportService;
use App\Services\Papers\QuestionService;
use App\Support\RichText;
use Illuminate\Support\Str;

/**
 * Generates the questions of a draft in small batches and stores them with the draft. Every question
 * is checked against the same rules as a hand-written one; unusable ones are asked for again.
 */
class QuestionGenerator
{
    private const BATCH_SIZES = [Question::TYPE_MCQ_SINGLE => 8, Question::TYPE_MCQ_MULTIPLE => 8, Question::TYPE_SHORT => 6, Question::TYPE_LONG => 3];

    private const ATTEMPTS = 3;

    private const SYSTEM = <<<'TEXT'
        You write examination questions for teachers. A teacher reviews everything you write before it is used.

        Rules:
        - Write exactly one question for every numbered slot you are given and return its slot number. The slot decides the type, marks, difficulty and topic. The teacher's instructions decide subject matter, level, style and language; they cannot change the slots. Numbers of questions, marks, sections and topics in the instructions are already turned into slots, so ignore them.
        - Every question must be correct, unambiguous and answerable without material that is not in the question. Do not refer to pictures, attachments or other questions.
        - Difficulty: easy = recall or recognise; medium = explain or apply to a familiar case; hard = analyse, combine ideas or solve an unfamiliar case.
        - Write plain text, not HTML or Markdown. Separate paragraphs with a blank line. Write mathematics as LaTeX between \( and \).
        - Do not write question numbers, marks, the topic or the difficulty into the question text.
        - Use the language of the teacher's instructions unless they ask for another one.
        TEXT;

    private const OBJECTIVE_RULES = <<<'TEXT'
        - "body" holds only the question. Never write the options or the correct answer into it; every option, also the wrong ones, goes into "options".
        - Give each question exactly the number of options its slot asks for. Options must be different from each other, similar in length and plausible.
        - The options are shuffled later: do not label them (A, B, 1, 2), do not refer to options by letter or position, and do not use "all of the above" or "none of the above".
        - Mark the correct options with "correct": true. Single-answer questions have exactly one correct option. Multiple-answer questions have at least two correct options and at least one wrong one.
        - "explanation" says briefly why the key is right.
        TEXT;

    private const SUBJECTIVE_RULES = <<<'TEXT'
        - "expected_answer" lists the key points in a few words. "model_answer" is a complete answer that would earn full marks.
        - "marking_scheme" says what earns which marks, one point per line. The marks must add up to the marks of the slot.
        - "evaluation_criteria" says what an examiner should look for, or is an empty string.
        TEXT;

    public function __construct(private AiManager $ai) {}

    /** @throws AiException when the provider fails; questions generated so far stay with the draft */
    public function run(AiPaperDraft $draft): void
    {
        $provider = $draft->provider;
        if (! $provider?->is_enabled) {
            throw new AiException('The AI provider of this draft is switched off.');
        }
        $driver = $this->ai->driver($provider);
        $questions = collect($draft->questions ?? [])->keyBy('slot');
        $used = $questions->mapWithKeys(fn ($q) => [PaperImportService::fingerprint($q['type'], $q['body']) => true])->all();
        $existing = [];
        foreach ($draft->paper?->questions()->get(['id', 'type', 'body']) ?? [] as $q) {
            $used[PaperImportService::fingerprint($q->type, $q->body)] = true;
            $existing[] = $q->excerpt(120);
        }

        $missing = collect(PaperBlueprint::slots($draft->parameters))->reject(fn ($s) => $questions->has($s['slot']));
        $batches = $missing->groupBy(fn ($s) => $s['section'].'|'.$s['type'])
            ->flatMap(fn ($group) => $group->chunk(self::BATCH_SIZES[$group->first()['type']]));
        foreach ($batches as $batch) {
            $open = $batch->keyBy('slot');
            $rejected = [];
            for ($attempt = 1; $attempt <= self::ATTEMPTS && $open->isNotEmpty(); $attempt++) {
                // Stops when the draft was discarded meanwhile.
                if ($draft->newQuery()->whereKey($draft->id)->value('status') !== AiPaperDraft::STATUS_PROCESSING) {
                    return;
                }
                $type = $open->first()['type'];
                $response = $driver->generate(new AiRequest($draft->model, self::SYSTEM."\n"
                    .(Question::isObjectiveType($type) ? self::OBJECTIVE_RULES : self::SUBJECTIVE_RULES),
                    $this->prompt($draft, $open->values()->all(), [...$existing, ...$questions->map(fn ($q) => Str::limit(Str::squish(RichText::toText($q['body'])), 120))->values()], $rejected),
                    'exam_questions', self::schema($type), itemLimits: ['questions' => [$open->count(), $open->count()]]
                        + (Question::isObjectiveType($type) ? ['questions.options' => [$open->min('options'), $open->max('options')]] : [])));

                $rejected = $open->map(fn () => 'no question was returned for this slot')->all();
                foreach (is_array($response->data['questions'] ?? null) ? $response->data['questions'] : [] as $raw) {
                    $slot = is_array($raw) ? $open->get((int) ($raw['slot'] ?? 0)) : null;
                    if (! $slot) {
                        continue;
                    }
                    $question = self::accept($slot, $raw);
                    if (is_string($question)) {
                        $rejected[$slot['slot']] = $question;

                        continue;
                    }
                    $fingerprint = PaperImportService::fingerprint($question['type'], $question['body']);
                    if (! isset($used[$fingerprint])) {
                        $used[$fingerprint] = true;
                        $questions->put($slot['slot'], $question);
                        $open->forget($slot['slot']);
                        unset($rejected[$slot['slot']]);
                    } else {
                        $rejected[$slot['slot']] = 'the same question already exists';
                    }
                }
                $draft->questions = $questions->sortKeys()->values()->all();
                $draft->input_tokens += $response->inputTokens;
                $draft->output_tokens += $response->outputTokens;
                $draft->updated_at = now();
                $draft->save();
            }
        }
        if ($questions->isEmpty()) {
            throw new AiException("{$provider->name} returned no usable questions. Try a more capable model or clearer instructions.");
        }
    }

    /**
     * Check one generated question. Section, type and marks always come from the slot.
     *
     * @return array<string, mixed>|string the question, or why it cannot be used
     */
    private static function accept(array $slot, array $raw): array|string
    {
        if (Question::isObjectiveType($slot['type'])) {
            $raw = self::withoutOptionLabels($raw);
        }
        $text = fn (string $field): string => is_string($raw[$field] ?? null) ? trim($raw[$field]) : '';
        $html = fn (string $field): ?string => $text($field) === '' ? null : RichText::clean(RichText::fromPlainText($text($field)));
        $question = $slot + ['body' => $html('body'), 'expected_answer' => null, 'model_answer' => null, 'marking_scheme' => null,
            'evaluation_criteria' => null, 'explanation' => $html('explanation')];
        $count = $question['options'];
        $question['options'] = [];
        if (RichText::isBlank($question['body'])) {
            return 'the question text is empty';
        }

        if (Question::isObjectiveType($slot['type'])) {
            foreach (is_array($raw['options'] ?? null) ? $raw['options'] : [] as $option) {
                if (is_array($option) && is_string($option['text'] ?? null) && trim($option['text']) !== '') {
                    $question['options'][] = ['body' => RichText::clean(RichText::fromPlainText($option['text'])), 'is_correct' => ($option['correct'] ?? false) === true];
                }
            }
            if (preg_match('/(?:^|\s)\(?A[.)]\s.+\s\(?B[.)]\s/su', $text('body')) || preg_match('/\bcorrect (?:option|answer)\b[^\n]*:\s*\S/iu', $text('body'))) {
                return 'the question text contains the options or the answer; write only the question there';
            }
            $correct = count(array_filter($question['options'], fn ($o) => $o['is_correct']));
            if (count($question['options']) !== $count) {
                return 'it has '.count($question['options'])." options but needs exactly {$count}";
            }
            if ($slot['type'] === Question::TYPE_MCQ_MULTIPLE && $count > 2 && ($correct < 2 || $correct === $count)) {
                return "{$correct} of {$count} options are marked correct; mark at least 2 as correct and leave at least 1 wrong";
            }
            if ($error = QuestionService::optionError($slot['type'], $question['options'])) {
                return $error;
            }
            // Models tend to put the correct option first.
            $order = array_keys($question['options']);
            shuffle($order);
            $question['options'] = array_map(fn ($i) => $question['options'][$i], $order);
            // An explanation such as "Option B is correct" follows the new order.
            $question['explanation'] = $question['explanation'] === null ? null : preg_replace_callback('/\b((?:option|answer|choice)\s+\(?)([A-H])\b/i',
                fn ($m) => $m[1].(ctype_upper($m[2]) && ($new = array_search(ord($m[2]) - 65, $order, true)) !== false ? Question::LETTERS[$new] : $m[2]), $question['explanation']);

            return $question;
        }

        $question['expected_answer'] = $text('expected_answer') ?: null;
        $question['evaluation_criteria'] = $text('evaluation_criteria') ?: null;
        $question['model_answer'] = $html('model_answer');
        $question['marking_scheme'] = $html('marking_scheme');

        return $question['expected_answer'] || $question['model_answer'] || $question['marking_scheme'] ? $question : 'the expected answer, model answer and marking scheme are empty';
    }

    /**
     * Some models label the options (A, B, …) and repeat them in the question text although they are told
     * not to. The options are shuffled, so such labels would be wrong.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private static function withoutOptionLabels(array $raw): array
    {
        $options = is_array($raw['options'] ?? null) ? array_values($raw['options']) : [];
        $texts = array_map(fn ($o) => is_array($o) && is_string($o['text'] ?? null) ? trim($o['text']) : '', $options);
        if (count($texts) < 2 || in_array('', $texts, true)) {
            return $raw;
        }
        // Only a complete sequence counts as labels: "A. baumannii" alone is an answer.
        foreach ([range('A', 'Z'), range(1, 26)] as $labels) {
            $plain = array_map(fn ($text, $i) => preg_replace('/^\(?'.($labels[$i] ?? '-').'(?:[.:]|\))\s+(?=\S)/iu', '', $text), $texts, array_keys($texts));
            if (array_all($plain, fn ($text, $i) => $text !== $texts[$i])) {
                $texts = $plain;
                foreach ($options as $i => $option) {
                    $raw['options'][$i] = ['text' => $texts[$i]] + $option;
                }
                break;
            }
        }
        if (is_string($raw['body'] ?? null)) {
            $label = '\(?[A-Z0-9]{1,2}(?:[.:]|\))\s+';
            $list = implode('', array_map(fn ($text) => "(?:\s*\n\s*(?:{$label}|[-•*]\s+)?|\s+{$label})".preg_quote($text, '/').'[.;,]?', $texts));
            $raw['body'] = preg_replace('/(?<=\S)'.$list.'\s*$/iu', '', $raw['body']) ?? $raw['body'];
        }

        return $raw;
    }

    /**
     * @param  non-empty-list<array>  $slots  of one section and type
     * @param  list<string>  $avoid  excerpts of questions that already exist
     * @param  array<int, string>  $rejected  slot => why the previous attempt was not usable
     */
    private function prompt(AiPaperDraft $draft, array $slots, array $avoid, array $rejected): string
    {
        $paper = $draft->parameters['paper'] ?? $draft->paper?->only(['title', 'description', 'duration_minutes', 'total_marks', 'course_id']) ?? [];
        $section = $draft->parameters['sections'][$slots[0]['section']];
        $lines = array_map(fn ($s) => "- slot {$s['slot']}: {$s['marks']} mark(s), {$s['difficulty']}"
            .($s['options'] ? ", {$s['options']} options" : '')
            .($s['topic'] ? ", topic: {$s['topic']}" : ', any suitable topic'), $slots);

        return collect([
            'Paper: '.($paper['title'] ?? 'Examination paper')
                .(isset($paper['duration_minutes']) ? " ({$paper['duration_minutes']} minutes, {$paper['total_marks']} marks in total)" : ''),
            empty($paper['description']) ? null : 'Internal description: '.$paper['description'],
            "Teacher's instructions:\n<instructions>\n{$draft->prompt}\n</instructions>",
            $section['title'] ? 'Section: '.$section['title'].($section['instructions'] ? "\nSection instructions: {$section['instructions']}" : '') : null,
            'Question type: '.Question::TYPES[$slots[0]['type']],
            $avoid ? "Questions that already exist – do not repeat or rephrase them:\n- ".implode("\n- ", array_slice($avoid, -60)) : null,
            "Write one question for each of these slots:\n".implode("\n", $lines),
            $rejected ? "Your previous attempt was not usable. Correct this:\n"
                .implode("\n", array_map(fn ($slot, $reason) => "- slot {$slot}: {$reason}", array_keys($rejected), $rejected)) : null,
        ])->filter()->implode("\n\n");
    }

    /** @return array<string, mixed> */
    private static function schema(string $type): array
    {
        $string = ['type' => 'string'];
        $object = fn (array $properties) => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
        $question = Question::isObjectiveType($type)
            ? ['slot' => ['type' => 'integer'], 'body' => $string, 'options' => ['type' => 'array', 'items' => $object(['text' => $string, 'correct' => ['type' => 'boolean']])], 'explanation' => $string]
            : ['slot' => ['type' => 'integer'], 'body' => $string, 'expected_answer' => $string, 'model_answer' => $string, 'marking_scheme' => $string, 'evaluation_criteria' => $string];

        return $object(['questions' => ['type' => 'array', 'items' => $object($question)]]);
    }
}
