<?php

namespace App\Services\Papers;

use App\Models\Paper;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Exam\ExamRuleException;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;

/** Creates and maintains the questions of a paper. A question always belongs to one paper. */
class QuestionService
{
    public const RICH_FIELDS = ['body', 'model_answer', 'marking_scheme', 'explanation'];

    public const TEXT_FIELDS = ['expected_answer', 'evaluation_criteria'];

    public function __construct(private AuditLogger $audit, private PaperService $papers) {}

    /**
     * Validate an MCQ option set. Returns an error message or null.
     *
     * @param  list<array{body: ?string, is_correct: bool}>  $options
     */
    public static function optionError(string $type, array $options): ?string
    {
        if (! Question::isObjectiveType($type)) {
            return null;
        }
        if (count($options) < 2) {
            return 'Multiple-choice questions need at least two options.';
        }
        if (count($options) > count(Question::LETTERS)) {
            return 'A question can have at most '.count(Question::LETTERS).' options.';
        }
        $texts = array_map(fn ($o) => mb_strtolower(RichText::toText($o['body'])), $options);
        if (count(array_unique($texts)) !== count($texts)) {
            return 'Options must be different from each other.';
        }
        $correct = count(array_filter($options, fn ($o) => $o['is_correct']));
        if ($correct === 0) {
            return 'Mark the correct option.';
        }
        if ($type === Question::TYPE_MCQ_SINGLE && $correct > 1) {
            return 'A single-answer question can have only one correct option. Choose "MCQ – multiple answers" instead.';
        }

        return null;
    }

    /** Clean rich-text and plain-text fields of question data. */
    public static function cleanData(array $data): array
    {
        foreach (self::RICH_FIELDS as $f) {
            if (array_key_exists($f, $data)) {
                $data[$f] = RichText::clean($data[$f]);
            }
        }
        foreach (self::TEXT_FIELDS as $f) {
            if (array_key_exists($f, $data)) {
                $data[$f] = trim((string) $data[$f]) ?: null;
            }
        }

        return $data;
    }

    /**
     * Create or update a question in a paper.
     *
     * @param  list<array{body: ?string, is_correct: bool}>  $options
     */
    public function save(Paper $paper, ?Question $question, array $data, array $options, User $by, ?int $position = null): Question
    {
        $this->papers->assertEditable($paper);
        if ($question && $question->paper_id !== $paper->id) {
            abort(404);
        }
        $data = self::cleanData($data);
        if (RichText::isBlank($data['body'] ?? null)) {
            throw new ExamRuleException('Enter the question text.');
        }
        $type = $data['type'];
        if (Question::isObjectiveType($type)) {
            $options = array_values(array_map(fn ($o) => ['body' => RichText::clean($o['body'] ?? ''), 'is_correct' => (bool) ($o['is_correct'] ?? false)],
                array_filter($options, fn ($o) => ! RichText::isBlank($o['body'] ?? null))));
            if ($error = self::optionError($type, $options)) {
                throw new ExamRuleException($error);
            }
            foreach (['expected_answer', 'model_answer', 'marking_scheme', 'evaluation_criteria'] as $f) {
                $data[$f] = null;
            }
        } else {
            $options = [];
            $data['negative_marks'] = 0;
        }
        if (! empty($data['paper_section_id']) && ! $paper->sections()->whereKey($data['paper_section_id'])->exists()) {
            throw new ExamRuleException('The selected section does not belong to this paper.');
        }

        return DB::transaction(function () use ($paper, $question, $data, $options, $by, $position) {
            $isNew = ! $question;
            $question ??= new Question(['paper_id' => $paper->id]);
            $old = $isNew ? [] : $question->only(['type', 'marks', 'negative_marks', 'paper_section_id']);
            $question->fill($data);
            $question->paper_id = $paper->id;
            if ($isNew) {
                $question->sort_order = (int) Question::where('paper_id', $paper->id)->max('sort_order') + 1;
                $question->created_by = $by->id;
            }
            $question->updated_by = $by->id;
            $question->save();

            $existing = $question->options()->get();
            foreach ($options as $i => $o) {
                $row = ['body' => $o['body'], 'is_correct' => $o['is_correct'], 'sort_order' => $i + 1];
                isset($existing[$i]) ? $existing[$i]->update($row) : $question->options()->create($row);
            }
            $existing->slice(count($options))->each->delete();

            $this->papers->renumber($paper, $position !== null || $isNew ? $question : null, $question->paper_section_id,
                $position ?? PHP_INT_MAX);
            $this->papers->touch($paper, $by);
            // Answer keys are never written to the audit log.
            $this->audit->log($isNew ? 'question.created' : 'question.updated', $paper, $old,
                $question->only(['id', 'type', 'marks', 'negative_marks', 'paper_section_id']), null, $by->id);

            return $question->load('options');
        });
    }

    public function delete(Paper $paper, Question $question, User $by): void
    {
        $this->papers->assertEditable($paper);
        abort_unless($question->paper_id === $paper->id, 404);
        DB::transaction(function () use ($paper, $question, $by) {
            $question->delete();
            $this->papers->renumber($paper);
            $this->papers->touch($paper, $by);
        });
        $this->audit->log('question.deleted', $paper, ['question_id' => $question->id], [], null, $by->id);
    }

    /** Duplicate a question within its paper, directly after the original. */
    public function duplicate(Paper $paper, Question $question, User $by): Question
    {
        $this->papers->assertEditable($paper);
        abort_unless($question->paper_id === $paper->id, 404);

        return DB::transaction(function () use ($paper, $question, $by) {
            $copy = $this->cloneInto($question->load('options'), $paper, $question->paper_section_id, $question->sort_order, $by);
            $position = Question::where('paper_id', $paper->id)->where('paper_section_id', $question->paper_section_id)
                ->orderBy('sort_order')->orderBy('id')->pluck('id')->search($question->id) + 1;
            $this->papers->renumber($paper, $copy, $question->paper_section_id, $position);
            $this->papers->touch($paper, $by);

            return $copy;
        });
    }

    /** Copy questions into another (draft) paper as independent questions. Returns the number copied. */
    public function copyTo(Paper $from, array $questionIds, Paper $target, ?int $sectionId, User $by): int
    {
        $this->papers->assertEditable($target);
        if ($sectionId && ! $target->sections()->whereKey($sectionId)->exists()) {
            throw new ExamRuleException('The selected section does not belong to the destination paper.');
        }
        $questions = $from->questions()->with('options')->whereIn('id', $questionIds)->get();

        return DB::transaction(function () use ($questions, $target, $sectionId, $by, $from) {
            $next = (int) Question::where('paper_id', $target->id)->max('sort_order');
            foreach ($questions as $q) {
                $this->cloneInto($q, $target, $sectionId, ++$next, $by);
            }
            $this->papers->renumber($target);
            $this->papers->touch($target, $by);
            $this->audit->log('question.copied', $target, [], ['from_paper' => $from->id, 'count' => $questions->count()], null, $by->id);

            return $questions->count();
        });
    }

    /** Low-level copy of a question (with options) into a paper. */
    public function cloneInto(Question $q, Paper $target, ?int $sectionId, int $sortOrder, User $by): Question
    {
        $copy = $q->replicate(['paper_id', 'paper_section_id', 'sort_order', 'created_by', 'updated_by']);
        $copy->forceFill(['paper_id' => $target->id, 'paper_section_id' => $sectionId, 'sort_order' => $sortOrder,
            'created_by' => $by->id, 'updated_by' => $by->id])->save();
        foreach ($q->options as $o) {
            $copy->options()->create($o->only(['body', 'is_correct', 'sort_order']));
        }

        return $copy;
    }
}
