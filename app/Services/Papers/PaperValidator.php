<?php

namespace App\Services\Papers;

use App\Models\Paper;
use App\Models\Question;
use App\Support\RichText;
use Illuminate\Support\Collection;

/**
 * Checks whether a paper is complete and consistent enough to be submitted for review or approved.
 * Errors block submission/approval; warnings are informational.
 */
class PaperValidator
{
    /**
     * @return list<array{level: 'error'|'warning', message: string, question_id?: int}>
     */
    public function problems(Paper $paper, ?Collection $questions = null): array
    {
        $questions ??= $paper->questions()->with('options')->get();
        $sections = $paper->relationLoaded('sections') ? $paper->sections : $paper->sections()->get();
        $p = [];
        $err = function (string $m, ?int $qid = null) use (&$p) {
            $p[] = array_filter(['level' => 'error', 'message' => $m, 'question_id' => $qid]);
        };
        $warn = function (string $m, ?int $qid = null) use (&$p) {
            $p[] = array_filter(['level' => 'warning', 'message' => $m, 'question_id' => $qid]);
        };

        if ($questions->isEmpty()) {
            $err('The paper has no questions yet.');

            return $p;
        }
        if ((int) $paper->duration_minutes < 1) {
            $err('Set a duration of at least one minute.');
        }

        $number = $questions->values()->mapWithKeys(fn ($q, $i) => [$q->id => $i + 1]);
        foreach ($questions as $q) {
            $n = 'Question '.$number[$q->id];
            if (RichText::isBlank($q->body)) {
                $err("{$n} has no question text.", $q->id);
            }
            if ((float) $q->marks <= 0) {
                $err("{$n} must carry more than zero marks.", $q->id);
            }
            if ((float) $q->negative_marks > (float) $q->marks) {
                $warn("{$n}: negative marks are higher than the marks for a correct answer.", $q->id);
            }
            if ($q->isObjective()) {
                $options = $q->options;
                if ($options->count() < 2) {
                    $err("{$n} needs at least two options.", $q->id);
                }
                if ($options->contains(fn ($o) => RichText::isBlank($o->body))) {
                    $err("{$n} has an empty option.", $q->id);
                }
                $texts = $options->map(fn ($o) => mb_strtolower(RichText::toText($o->body)));
                if ($texts->unique()->count() !== $texts->count()) {
                    $err("{$n} has duplicate options.", $q->id);
                }
                $correct = $options->where('is_correct', true)->count();
                if ($correct === 0) {
                    $err("{$n} has no correct option marked.", $q->id);
                } elseif ($q->type === Question::TYPE_MCQ_SINGLE && $correct > 1) {
                    $err("{$n} is single-answer but has {$correct} correct options.", $q->id);
                }
            } elseif (! $q->hasAnswerKey()) {
                $err("{$n} needs an answer key (expected answer, model answer or marking scheme).", $q->id);
            }
        }

        // Sections
        $bySection = $questions->groupBy(fn ($q) => $q->paper_section_id ?? 0);
        foreach ($sections as $s) {
            $items = $bySection[$s->id] ?? collect();
            if ($items->isEmpty()) {
                $warn("Section \"{$s->title}\" has no questions.");

                continue;
            }
            if ($s->pick_count && $s->pick_count > $items->count()) {
                $err("Section \"{$s->title}\" picks {$s->pick_count} questions but contains only {$items->count()}.");
            }
            if ($s->total_marks !== null) {
                $sectionMax = $this->groupMax($items, $s->pick_count);
                if (abs($sectionMax - (float) $s->total_marks) > 0.001) {
                    $err("Section \"{$s->title}\" should total ".self::fmt($s->total_marks).' marks but its questions give '.self::fmt($sectionMax).'.');
                }
            }
        }

        // Random selection must give every candidate the same maximum
        $random = $paper->questions_per_candidate || $sections->whereNotNull('pick_count')->isNotEmpty();
        if ($paper->questions_per_candidate && $paper->questions_per_candidate > $questions->count()) {
            $err("Questions per candidate ({$paper->questions_per_candidate}) is more than the {$questions->count()} questions in the paper.");
        }
        if ($random && $questions->map(fn ($q) => (float) $q->marks)->unique()->count() > 1) {
            $err('Random question selection is enabled, so every question must carry the same marks.');
        }

        // Declared total vs. obtainable marks
        $max = $this->maxMarks($paper, $questions, $sections);
        if (abs($max - (float) $paper->total_marks) > 0.001) {
            $err('The paper is set to '.self::fmt($paper->total_marks).' total marks but its questions add up to '.self::fmt($max).'.');
        }

        // Examination compatibility
        $hasSubjective = $questions->contains(fn ($q) => ! $q->isObjective());
        foreach ($paper->exams()->get(['id', 'title', 'result_policy', 'duration_minutes', 'passing_marks']) as $exam) {
            if ($hasSubjective && $exam->result_policy === 'instant') {
                $warn("Examination \"{$exam->title}\" publishes results instantly, but this paper has questions that need manual marking.");
            }
            if ($exam->passing_marks !== null && (float) $exam->passing_marks > $max + 0.001) {
                $err("Examination \"{$exam->title}\" has a pass mark of ".self::fmt($exam->passing_marks).', more than the '.self::fmt($max).' marks this paper gives, so every candidate would fail.');
            }
        }

        return $p;
    }

    /** @return list<string> */
    public function errors(Paper $paper): array
    {
        return array_column(array_filter($this->problems($paper), fn ($x) => $x['level'] === 'error'), 'message');
    }

    /** Maximum marks a candidate can obtain, taking random selection into account. */
    public function maxMarks(Paper $paper, ?Collection $questions = null, ?Collection $sections = null): float
    {
        $questions ??= $paper->questions()->get(['id', 'paper_section_id', 'marks']);
        $sections ??= $paper->sections()->get();
        $sections = $sections->keyBy('id');
        $total = 0.0;
        foreach ($questions->groupBy(fn ($q) => $q->paper_section_id ?? 0) as $sid => $group) {
            $total += $this->groupMax($group, $sid ? $sections->get($sid)?->pick_count : null);
        }
        if ($paper->questions_per_candidate && $questions->isNotEmpty()) {
            $total = min($total, $questions->avg(fn ($q) => (float) $q->marks) * $paper->questions_per_candidate);
        }

        return round($total, 2);
    }

    private function groupMax(Collection $items, ?int $pick): float
    {
        $marks = $items->map(fn ($q) => (float) $q->marks)->sortDesc()->values();

        return (float) ($pick ? $marks->take($pick)->sum() : $marks->sum());
    }

    public static function fmt(mixed $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }
}
