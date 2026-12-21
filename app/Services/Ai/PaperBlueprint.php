<?php

namespace App\Services\Ai;

use App\Models\Paper;
use App\Models\PaperSection;
use App\Models\Question;
use App\Services\Papers\PaperValidator;

/**
 * Turns the structure chosen on the generation form into one numbered slot per question. The slots
 * fix section, type, marks, difficulty and topic here, so the counts are exact and are not left to
 * the model.
 *
 * @phpstan-type Slot array{slot: int, section: int, type: string, marks: float, negative_marks: float, options: ?int, difficulty: string, topic: ?string}
 */
final class PaperBlueprint
{
    public const MAX_QUESTIONS = 100;

    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    /**
     * @param  array{sections: list<array>, difficulty: array<string, int>, topics?: list<array{name: string, count: int}>}  $parameters
     * @return list<Slot>
     */
    public static function slots(array $parameters): array
    {
        $slots = [];
        foreach (array_values($parameters['sections']) as $s => $section) {
            foreach ($section['rows'] as $row) {
                $objective = Question::isObjectiveType($row['type']);
                for ($i = 0; $i < (int) $row['count']; $i++) {
                    $slots[] = ['slot' => count($slots) + 1, 'section' => $s, 'type' => $row['type'], 'marks' => (float) $row['marks'],
                        'negative_marks' => $objective ? (float) ($row['negative_marks'] ?? 0) : 0.0,
                        'options' => $objective ? (int) ($row['options'] ?? 4) : null];
                }
            }
        }
        $total = count($slots);

        // Topics are spread over the whole paper; questions beyond the listed counts have no fixed topic.
        $topics = collect($parameters['topics'] ?? [])->pluck('count', 'name')->map(fn ($n) => (int) $n)->all();
        $topicOrder = self::spread($topics + ['' => max(0, $total - array_sum($topics))], $total);
        foreach ($slots as $i => &$slot) {
            $slot['topic'] = ($topicOrder[$i] ?? '') === '' ? null : (string) $topicOrder[$i];
        }
        unset($slot);

        // Difficulty is spread topic by topic, so no topic ends up with only easy or only hard questions.
        $byTopic = collect($slots)->sortBy(fn ($slot) => [$slot['topic'] ?? '', $slot['slot']])->keys()->all();
        $levels = self::spread(self::quotas($parameters['difficulty'], $total), $total);
        foreach ($byTopic as $position => $i) {
            $slots[$i]['difficulty'] = $levels[$position];
        }

        return $slots;
    }

    /**
     * Whole numbers that follow the percentages and add up to $total (largest remainder).
     *
     * @param  array<string, int>  $percentages
     * @return array<string, int>
     */
    public static function quotas(array $percentages, int $total): array
    {
        $exact = array_map(fn ($p) => $total * (int) $p / 100, $percentages);
        $quotas = array_map(fn ($x) => (int) floor($x), $exact);
        $remainders = array_map(fn ($x) => $x - floor($x), $exact);
        arsort($remainders);
        foreach (array_slice(array_keys($remainders), 0, $total - array_sum($quotas)) as $key) {
            $quotas[$key]++;
        }

        return $quotas;
    }

    /**
     * Lay out keys evenly according to their quotas (which add up to $total).
     *
     * @param  array<string, int>  $quotas
     * @return list<string>
     */
    private static function spread(array $quotas, int $total): array
    {
        $used = array_fill_keys(array_keys($quotas), 0);
        $order = [];
        for ($i = 1; $i <= $total; $i++) {
            $best = null;
            $bestLag = null;
            foreach ($quotas as $key => $quota) {
                $lag = $quota * $i / $total - $used[$key];
                if ($used[$key] < $quota && ($best === null || $lag > $bestLag)) {
                    [$best, $bestLag] = [$key, $lag];
                }
            }
            $used[$best]++;
            $order[] = (string) $best;
        }

        return $order;
    }

    /** Marks one candidate can earn. Reads unvalidated form input; unusable rows count as nothing. */
    public static function totalMarks(mixed $sections, mixed $perCandidate = null): float
    {
        $number = fn (mixed $value): float => is_numeric($value) ? max(0.0, (float) $value) : 0.0;
        $models = collect();
        $questions = collect();
        foreach (is_array($sections) ? array_values($sections) : [] as $i => $section) {
            $models->push((new PaperSection)->forceFill(['id' => $i + 1, 'pick_count' => (int) $number($section['pick_count'] ?? null) ?: null]));
            foreach (is_array($section['rows'] ?? null) ? $section['rows'] : [] as $row) {
                $count = min(self::MAX_QUESTIONS + 1, (int) $number($row['count'] ?? null));
                for ($n = 0; $n < $count; $n++) {
                    $questions->push((new Question)->forceFill(['paper_section_id' => $i + 1, 'marks' => $number($row['marks'] ?? null)]));
                }
            }
        }

        return (new PaperValidator)->maxMarks(new Paper(['questions_per_candidate' => (int) $number($perCandidate) ?: null]), $questions, $models);
    }

    /**
     * Topic counts written in the instructions as a "Questions per topic" list with lines such as
     * "- Kidney: 3". Lines whose [placeholder] was not filled in are left out.
     *
     * @return list<array{name: string, count: int}>
     */
    public static function topicsFrom(string $instructions): array
    {
        if (! preg_match('/^[^\p{L}\n]*questions per topic\b[^\n]*\n(.*)/imsu', str_replace(["\r\n", "\r"], "\n", $instructions), $list)) {
            return [];
        }
        $topics = [];
        foreach (explode("\n", ltrim($list[1], "\n")) as $line) {
            if (preg_match('/^\s*(?:[-*•]\s*|\d+[.)]\s+)?(.+)[:=–—-]\s*(\d{1,3})(?:\s*questions?)?\s*\.?\s*$/iu', $line, $topic)) {
                if ((int) $topic[2] > 0 && ! str_contains($topic[1], '[')) {
                    $topics[] = ['name' => trim($topic[1]), 'count' => (int) $topic[2]];
                }
            } elseif (! preg_match('/^\s*(?:[-*•]|\d+[.)]\s)/u', $line)) {
                break;
            }
        }

        return $topics;
    }

    /**
     * Conflicts between the structure and the paper settings that would block approval later.
     *
     * @param  array<string, mixed>  $paper  total_marks and questions_per_candidate
     * @param  list<array>  $sections
     * @return list<string>
     */
    public static function problems(array $paper, array $sections): array
    {
        $slots = collect(self::slots(['sections' => $sections, 'difficulty' => ['medium' => 100]]));
        $problems = [];
        $models = collect(array_values($sections))->map(fn ($s, $i) => (new PaperSection)->forceFill(['id' => $i + 1, 'pick_count' => $s['pick_count'] ?? null]));
        foreach ($models as $i => $section) {
            $count = $slots->where('section', $i)->count();
            if ($section->pick_count > $count) {
                $problems[] = 'Section '.($i + 1)." gives each candidate {$section->pick_count} questions but has only {$count}.";
            }
        }
        $perCandidate = $paper['questions_per_candidate'] ?? null;
        if ($perCandidate > $slots->count()) {
            $problems[] = "Questions per candidate ({$perCandidate}) is more than the {$slots->count()} questions to generate.";
        }
        if (($perCandidate || $models->contains(fn ($s) => $s->pick_count)) && $slots->pluck('marks')->unique()->count() > 1) {
            $problems[] = 'When candidates get a random selection, every question must carry the same marks.';
        }
        $questions = $slots->map(fn ($s) => (new Question)->forceFill(['paper_section_id' => $s['section'] + 1, 'marks' => $s['marks']]));
        $max = (new PaperValidator)->maxMarks(new Paper(['questions_per_candidate' => $perCandidate]), $questions, $models);
        if (abs($max - (float) $paper['total_marks']) > 0.001) {
            $problems[] = 'The questions give '.PaperValidator::fmt($max).' marks but the paper is set to '.PaperValidator::fmt($paper['total_marks']).' total marks.';
        }

        return $problems;
    }
}
