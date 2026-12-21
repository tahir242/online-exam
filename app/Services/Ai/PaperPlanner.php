<?php

namespace App\Services\Ai;

use App\Jobs\PlanPaperJob;
use App\Models\AiProvider;
use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Reads the paper setup (questions, marks, topics, difficulty, time) out of free-text instructions so
 * the generation form can be filled in. The author checks the form; nothing is generated here.
 */
class PaperPlanner
{
    private const TTL = 3600;

    private const NUMBER_WORDS = ['one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen', 'twenty'];

    private const DEFAULT_MARKS = [Question::TYPE_MCQ_SINGLE => 1.0, Question::TYPE_MCQ_MULTIPLE => 2.0, Question::TYPE_SHORT => 2.0, Question::TYPE_LONG => 5.0];

    private const SYSTEM = <<<'TEXT'
        You read a teacher's description of an examination paper and fill in a form. You do not write questions.

        Rules:
        - Copy only what the description says. Use 0 for a number and an empty string for a text that is not stated. Never guess a number.
        - "title": a short title for the paper. When the description names none, make one from the subject and the kind of examination, for example "Pharmacology Final".
        - "sections": one entry for each section the description names. Without named sections use one entry with an empty title. "questions" has one entry for each kind of question, with how many there are ("count") and the marks of one question ("marks_each").
        - A topic is not a section. "2 questions about the kidney" says which topic some of the questions have; it does not add questions and belongs in "topics" only.
        - Question types: mcq_single = multiple choice with one correct answer (also "MCQ", "objective"); mcq_multiple = multiple choice with several correct answers; short = short answer; long = long answer, essay or case.
        - "negative_marks" are the marks lost for a wrong multiple-choice answer. "options" is the number of choices of a multiple-choice question.
        - "answer_count" is how many questions of the section each candidate gets when that is fewer than the section has, otherwise 0.
        - "topics" lists only topics for which the description gives a number of questions. Do not list other topics.
        - "difficulty" holds percentages. Use 0 for all three when the description gives none.
        - "total_marks" and "duration_minutes" are for the whole paper.
        TEXT;

    public function __construct(private AiManager $ai) {}

    /** Queue the reading, because a local model can take longer than a web request may. */
    public function request(AiProvider $provider, string $instructions, User $by): string
    {
        $id = (string) Str::uuid();
        Cache::put(self::key($id), ['user' => $by->id, 'status' => 'queued'], self::TTL);
        PlanPaperJob::dispatch($id, $provider->id, $instructions);

        return $id;
    }

    /** @return array{status: string, plan?: array<string, mixed>, error?: string}|null null when unknown or of another user */
    public function result(string $id, User $by): ?array
    {
        $state = Cache::get(self::key($id));

        return $state && $state['user'] === $by->id ? array_diff_key($state, ['user' => null]) : null;
    }

    /** Called by the queue. */
    public function run(string $id, int $providerId, string $instructions): void
    {
        $state = Cache::get(self::key($id));
        // Claimed once: the queue can hand a long job out twice.
        if (! $state || ! Cache::add(self::key($id).':claimed', true, self::TTL)) {
            return;
        }
        Cache::put(self::key($id), ['status' => 'running'] + $state, self::TTL);
        try {
            $provider = AiProvider::where('is_enabled', true)->find($providerId) ?? throw new AiException('The AI provider is switched off.');
            Cache::put(self::key($id), ['status' => 'ready', 'plan' => $this->read($provider, $instructions)] + $state, self::TTL);
        } catch (AiException $e) {
            $this->fail($id, $e->getMessage());
        }
    }

    public function fail(string $id, string $error): void
    {
        if ($state = Cache::get(self::key($id))) {
            Cache::put(self::key($id), ['status' => 'failed', 'error' => $error] + $state, self::TTL);
        }
    }

    /**
     * @return array{title: string, code: string, duration_minutes: ?int, total_marks: ?float, sections: list<array>, difficulty: ?array<string, int>, topics: list<array{name: string, count: int}>, notes: list<string>}
     *
     * @throws AiException
     */
    public function read(AiProvider $provider, string $instructions): array
    {
        $data = $this->ai->driver($provider)->generate(new AiRequest($provider->default_model, self::SYSTEM,
            "Description of the paper:\n<description>\n{$instructions}\n</description>", 'paper_setup', self::schema(), 4000))->data;

        $notes = [];
        $suggested = [];
        // Plain statements are read directly, because small models overlook some of them.
        $total = self::writtenTotal($instructions) ?? self::number($data['total_marks'] ?? 0);
        $total = $total > 0 && self::stated($total, $instructions) ? $total : null;
        $topics = self::topics($data['topics'] ?? [], $instructions);
        $written = self::writtenRows($instructions);
        $named = preg_match('/\b(?:section|part)\s+(?:[A-Z]|\d+|one|two|three|four|[IVX]+)\b/i', $instructions) === 1;
        $sections = $this->sections($written && ! $named ? [['title' => '', 'questions' => $written]]
            : self::withoutTopicSections($data['sections'] ?? [], $topics), $instructions, $total, $notes, $suggested);
        if (! $sections) {
            $notes[] = 'Your instructions do not say how many questions you want. Set them under "Sections and questions".';
        }
        array_unshift($notes, ...self::countProblems($sections, $written));
        $minutes = self::writtenMinutes($instructions) ?? (int) self::number($data['duration_minutes'] ?? 0);
        $minutes = $minutes >= 1 && $minutes <= 1440 ? $minutes : null;
        $difficulty = self::difficulty($data['difficulty'] ?? [], $instructions);
        if (! $minutes) {
            $suggested[] = 'the time';
        }
        if (! $difficulty) {
            $suggested[] = 'the difficulty';
        }
        if ($suggested) {
            $notes[] = 'Suggested, because your instructions do not say: '.implode(', ', array_unique($suggested)).'.';
        }
        $title = Str::limit(self::text($data['title'] ?? ''), 250, '');

        return [
            'title' => $title, 'code' => self::code($title),
            'duration_minutes' => $minutes,
            'total_marks' => $total, 'sections' => $sections,
            'difficulty' => $difficulty,
            'topics' => $topics, 'notes' => $notes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $read  in the form of the schema
     * @param  list<string>  $notes
     * @param  list<string>  $suggested  values that are not in the instructions
     * @return list<array{title: string, instructions: string, pick_count: int|string, rows: list<array>}>
     */
    private function sections(array $read, string $instructions, ?float $total, array &$notes, array &$suggested): array
    {
        $sections = [];
        foreach (array_slice($read, 0, 20) as $section) {
            $rows = [];
            foreach (array_slice(self::items($section['questions'] ?? []), 0, 10) as $row) {
                $type = $row['type'] ?? null;
                $count = (int) self::number($row['count'] ?? 0);
                if (! is_string($type) || ! isset(Question::TYPES[$type]) || $count < 1) {
                    continue;
                }
                $options = (int) self::number($row['options'] ?? 0);
                $rows[] = ['type' => $type, 'count' => min($count, PaperBlueprint::MAX_QUESTIONS), 'marks' => round(self::number($row['marks_each'] ?? 0) * 4) / 4,
                    'negative_marks' => self::stated(self::number($row['negative_marks'] ?? 0), $instructions) ? self::number($row['negative_marks']) : 0,
                    'options' => $options >= 2 && $options <= count(Question::LETTERS) ? $options : 4];
            }
            if ($rows) {
                $pick = (int) self::number($section['answer_count'] ?? 0);
                $sections[] = ['title' => Str::limit(self::text($section['title'] ?? ''), 250, ''), 'instructions' => '',
                    'pick_count' => $pick > 0 && $pick < array_sum(array_column($rows, 'count')) ? $pick : '', 'rows' => $rows];
            }
        }

        $open = [];
        $known = 0.0;
        foreach ($sections as $s => $section) {
            $titles = array_map('mb_strtolower', array_column(array_slice($sections, 0, $s), 'title'));
            if ($section['title'] === '' || in_array(mb_strtolower($section['title']), $titles, true)) {
                $sections[$s]['title'] = 'Section '.chr(65 + $s);
            }
            foreach ($section['rows'] as $r => $row) {
                if (! self::stated($row['count'], $instructions)) {
                    $notes[] = "{$row['count']} × ".Question::TYPES[$row['type']].': this number is not in your instructions.';
                }
                $row['marks'] > 0 ? $known += $row['count'] * $row['marks'] : $open[] = [$s, $r];
            }
        }
        foreach ($open as [$s, $r]) {
            $row = $sections[$s]['rows'][$r];
            // One unknown can be worked out from the total.
            $left = $total && count($open) === 1 ? ($total - $known) / $row['count'] : 0;
            $fits = $left > 0 && fmod($left * 4, 1.0) === 0.0;
            $sections[$s]['rows'][$r]['marks'] = $marks = $fits ? $left : self::DEFAULT_MARKS[$row['type']];
            if ($fits) {
                $notes[] = Question::TYPES[$row['type']].': '.self::marksEach($marks).' was worked out from your total marks.';
            } else {
                $suggested[] = Question::TYPES[$row['type']].' ('.self::marksEach($marks).')';
            }
        }
        foreach ($sections as $s => $section) {
            foreach ($section['rows'] as $r => $row) {
                if (! in_array([$s, $r], $open, true) && ! self::stated($row['marks'], $instructions)) {
                    $suggested[] = Question::TYPES[$row['type']].' ('.self::marksEach($row['marks']).')';
                }
            }
        }

        return $sections;
    }

    private static function marksEach(float $marks): string
    {
        return ($marks + 0).($marks === 1.0 ? ' mark each' : ' marks each');
    }

    /**
     * Small models repeat topics as extra sections, which would add questions nobody asked for.
     *
     * @param  list<array{name: string, count: int}>  $topics
     * @return list<array<string, mixed>>
     */
    private static function withoutTopicSections(mixed $sections, array $topics): array
    {
        $names = array_map(fn (array $topic) => mb_strtolower($topic['name']), $topics);
        $sections = self::items($sections);
        $kept = array_values(array_filter($sections, fn (array $section) => ! in_array(mb_strtolower(self::text($section['title'] ?? '')), $names, true)));

        // A paper can really have one section for each topic.
        return $kept ?: $sections;
    }

    /**
     * Topics written as "8 questions about the heart and 5 on the kidney".
     *
     * @return list<array{name: string, count: int}>
     */
    private static function writtenTopics(string $text): array
    {
        preg_match_all('/(?<![\w.%])(\d{1,3}|'.implode('|', self::NUMBER_WORDS).')\s+(?:(?:more\s+)?(?:questions?|mcqs?|of\s+them)\s+)?(?:(?:should|must|will)\s+be\s+|are\s+)?'
            .'(?:on|about|from|covering)\s+(?:the\s+)?(\p{L}[\p{L}\p{N} \'-]{1,80}?)(?=\s*(?:[,;.:()\n]|$)|\s+(?:and|with|plus|in|at|of|for|should|must)\b)/iu', $text, $found, PREG_SET_ORDER);
        $topics = collect($found)->map(fn (array $m) => ['name' => $m[2], 'count' => is_numeric($m[1]) ? (int) $m[1] : array_search(strtolower($m[1]), self::NUMBER_WORDS, true) + 1])
            ->filter(fn (array $topic) => $topic['count'] > 0)->unique(fn (array $topic) => mb_strtolower($topic['name']));
        // "20 questions on physiology, 5 on the heart": the first is the subject of the whole paper.
        $total = array_sum(array_column(self::writtenRows($text), 'count')) ?: $topics->max('count');
        if ($topics->count() > 1 && $topics->sum('count') > $total) {
            $topics = $topics->reject(fn (array $topic) => $topic['count'] >= $total);
        }

        return $topics->take(50)->values()->all();
    }

    /**
     * Questions written as "10 MCQs of 1 mark" or "- two long questions, 5 marks each". Read directly,
     * because small models add or repeat rows.
     *
     * @return list<array<string, mixed>> in the form of the schema
     */
    private static function writtenRows(string $text): array
    {
        $number = '\d+(?:\.\d+)?|'.implode('|', self::NUMBER_WORDS);
        $value = fn (string $n): float => is_numeric($n) ? (float) $n : (float) (array_search(strtolower($n), self::NUMBER_WORDS, true) + 1);
        preg_match_all('/(?<![\w.%])(\d{1,3}|'.implode('|', self::NUMBER_WORDS).')[ \t]+'
            .'(?:(?!(?:marks?|minutes?|mins?|hours?|and|or|of|on|for|about|from|questions?|topics?|students?)\b)[a-z-]+[ \t]+){0,3}?'
            .'(?:(mcqs?|multiple[ -]choice|multiple[ -]answers?)|(short)|(long|essay))\b/i', $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $rows = [];
        foreach ($found as $i => $match) {
            // What belongs to these questions: up to the next ones, the end of the sentence or of the line.
            $start = $match[0][1] + strlen($match[0][0]);
            $rest = substr($text, $start, ($found[$i + 1][0][1] ?? strlen($text)) - $start);
            $rest = preg_split('/\R|[.;](?=\s|$)/', $rest)[0];
            $objective = ($match[2][0] ?? '') !== '';
            $multiple = $objective && preg_match('/multiple[ -](?:correct[ -])?answers?|several (?:correct )?answers|more than one|multi-?select/i', $match[0][0].$rest);
            $rows[] = [
                'type' => $objective ? ($multiple ? Question::TYPE_MCQ_MULTIPLE : Question::TYPE_MCQ_SINGLE)
                    : (($match[3][0] ?? '') !== '' ? Question::TYPE_SHORT : Question::TYPE_LONG),
                'count' => (int) $value($match[1][0]),
                'marks_each' => preg_match('/(?<![\w.-])('.$number.')[ -]*marks?\b(?!\s*(?:in\s+)?total)/i', $rest, $m) ? $value($m[1]) : 0,
                'negative_marks' => preg_match('/(\d+(?:\.\d+)?)\s*(?:marks?\s*)?negative|negative\D{0,20}?(\d+(?:\.\d+)?)/i', $rest, $m) ? (float) end($m) : 0,
                'options' => preg_match('/(\d+)\s*(?:options|choices)/i', $rest, $m) ? (int) $m[1] : 0,
            ];
        }

        return $rows;
    }

    /**
     * Compare the setup with the counts written in the instructions.
     *
     * @param  list<array<string, mixed>>  $written
     * @return list<string>
     */
    private static function countProblems(array $sections, array $written): array
    {
        $rows = collect($sections)->flatMap(fn (array $section) => $section['rows']);
        $problems = [];
        foreach (['multiple-choice' => [Question::TYPE_MCQ_SINGLE, Question::TYPE_MCQ_MULTIPLE], 'short' => [Question::TYPE_SHORT], 'long' => [Question::TYPE_LONG]] as $kind => $types) {
            $asked = collect($written)->whereIn('type', $types)->sum('count');
            $count = $rows->whereIn('type', $types)->sum('count');
            if ($asked && $asked !== $count) {
                $problems[] = "Your instructions seem to ask for {$asked} {$kind} question(s), but the setup has {$count}.";
            }
        }

        return $problems;
    }

    /** "45 minutes", "2 hours", "1.5 hours", "1 hour 30 minutes" – only when exactly one time is written. */
    private static function writtenMinutes(string $text): ?int
    {
        preg_match_all('/(?:(\d+(?:\.\d+)?)\s*-?\s*(?:hours?|hrs?)\b(?:\s*(?:and\s*)?(\d+)\s*(?:minutes?|mins?)\b)?)|(?:(\d+)\s*-?\s*(?:minutes?|mins?)\b)/i', $text, $times, PREG_SET_ORDER);
        $minutes = array_unique(array_map(fn (array $t): int => (int) round((float) ($t[1] ?: 0) * 60 + (float) ($t[2] ?? 0) + (float) ($t[3] ?? 0)), $times));

        return count($minutes) === 1 ? reset($minutes) : null;
    }

    /** "Total 50 marks", "total marks: 50", "50 marks in total". */
    private static function writtenTotal(string $text): ?float
    {
        return preg_match('/\btotal(?:\s+(?:marks?|of|is))*\s*[:=]?\s*(\d+(?:\.\d+)?)(?!\d|\s*(?:questions?|mcqs?|minutes?|%))/i', $text, $m)
            || preg_match('/(\d+(?:\.\d+)?)\s*(?:marks?\s+(?:in\s+)?total|total\s+marks?)\b/i', $text, $m) ? (float) $m[1] : null;
    }

    /** @return array<string, int>|null null when no percentages are stated */
    private static function difficulty(mixed $value, string $instructions): ?array
    {
        $percent = [];
        foreach (array_keys(PaperBlueprint::DIFFICULTIES) as $level) {
            $percent[$level] = preg_match('/(\d{1,3})\s*%\s*'.$level.'\b|\b'.$level.'\s*[:=-]?\s*(\d{1,3})\s*%/i', $instructions, $m) ? (int) end($m) : 0;
        }
        if (array_sum($percent) === 100) {
            return $percent;
        }
        foreach (array_keys(PaperBlueprint::DIFFICULTIES) as $level) {
            $percent[$level] = (int) self::number(is_array($value) ? $value[$level] ?? 0 : 0);
            if ($percent[$level] > 0 && ! self::stated($percent[$level], $instructions)) {
                return null;
            }
        }

        return array_sum($percent) === 100 ? $percent : null;
    }

    /**
     * A "Questions per topic" list is read exactly; otherwise the model's topics count when both the
     * topic and its number are in the instructions.
     *
     * @return list<array{name: string, count: int}>
     */
    private static function topics(mixed $value, string $instructions): array
    {
        if ($known = PaperBlueprint::topicsFrom($instructions) ?: self::writtenTopics($instructions)) {
            return $known;
        }

        return collect(self::items($value))
            ->map(fn (array $topic) => ['name' => Str::limit(self::text($topic['name'] ?? ''), 200, ''), 'count' => (int) self::number($topic['count'] ?? 0)])
            ->filter(fn (array $topic) => $topic['name'] !== '' && $topic['count'] > 0 && mb_stripos($instructions, $topic['name']) !== false && self::stated($topic['count'], $instructions))
            ->unique(fn (array $topic) => mb_strtolower($topic['name']))->take(50)->values()->all();
    }

    /** Whether the number is written in the text, in digits or in words. */
    private static function stated(float $number, string $text): bool
    {
        if ($number <= 0) {
            return false;
        }
        $word = fmod($number, 1.0) === 0.0 ? self::NUMBER_WORDS[(int) $number - 1] ?? null : null;

        return preg_match('/(?<![\d.])0*'.preg_quote((string) ($number + 0), '/').'(?:\.0+)?(?!\d|\.\d)/', $text) === 1
            || ($word && preg_match('/\b'.$word.'\b/i', $text) === 1);
    }

    private static function code(string $title): string
    {
        $base = Str::upper(Str::slug($title));
        if (strlen($base) > 24) {
            // Ends with a whole word where possible.
            $cut = substr($base, 0, 25);
            $base = str_contains($cut, '-') ? Str::beforeLast($cut, '-') : substr($cut, 0, 24);
        }
        $code = $base;
        for ($i = 2; $base !== '' && Paper::withTrashed()->where('code', $code)->exists(); $i++) {
            $code = "{$base}-{$i}";
        }

        return $code;
    }

    /** @return list<array<string, mixed>> */
    private static function items(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? max(0.0, min(10000.0, (float) $value)) : 0.0;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? Str::squish($value) : '';
    }

    private static function key(string $id): string
    {
        return 'ai-paper-plan:'.$id;
    }

    /** @return array<string, mixed> */
    private static function schema(): array
    {
        $string = ['type' => 'string'];
        $number = ['type' => 'number'];
        $integer = ['type' => 'integer'];
        $object = fn (array $properties) => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
        $list = fn (array $properties) => ['type' => 'array', 'items' => $object($properties)];

        return $object([
            'title' => $string, 'duration_minutes' => $integer, 'total_marks' => $number,
            'sections' => $list(['title' => $string, 'answer_count' => $integer,
                'questions' => $list(['type' => ['type' => 'string', 'enum' => array_keys(Question::TYPES)], 'count' => $integer,
                    'marks_each' => $number, 'negative_marks' => $number, 'options' => $integer])]),
            'difficulty' => $object(['easy' => $integer, 'medium' => $integer, 'hard' => $integer]),
            'topics' => $list(['name' => $string, 'count' => $integer]),
        ]);
    }
}
