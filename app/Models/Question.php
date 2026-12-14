<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A question that belongs to exactly one paper. */
class Question extends Model
{
    public const TYPE_MCQ_SINGLE = 'mcq_single';

    public const TYPE_MCQ_MULTIPLE = 'mcq_multiple';

    public const TYPE_SHORT = 'short';

    public const TYPE_LONG = 'long';

    public const TYPES = [
        self::TYPE_MCQ_SINGLE => 'MCQ – single answer',
        self::TYPE_MCQ_MULTIPLE => 'MCQ – multiple answers',
        self::TYPE_SHORT => 'Short question',
        self::TYPE_LONG => 'Long question',
    ];

    public const SHORT_TYPES = [
        self::TYPE_MCQ_SINGLE => 'MCQ', self::TYPE_MCQ_MULTIPLE => 'MCQ (multi)',
        self::TYPE_SHORT => 'Short', self::TYPE_LONG => 'Long',
    ];

    /** Option labels A–J. MCQs need at least two and at most ten options. */
    public const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];

    protected $fillable = ['paper_id', 'paper_section_id', 'sort_order', 'type', 'body', 'marks', 'negative_marks',
        'allow_partial_marks', 'expected_answer', 'model_answer', 'marking_scheme', 'evaluation_criteria', 'explanation',
        'attachment_path', 'created_by', 'updated_by'];

    protected $casts = ['allow_partial_marks' => 'boolean', 'marks' => 'decimal:2', 'negative_marks' => 'decimal:2'];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class)->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(PaperSection::class, 'paper_section_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('sort_order');
    }

    public static function isObjectiveType(?string $type): bool
    {
        return in_array($type, [self::TYPE_MCQ_SINGLE, self::TYPE_MCQ_MULTIPLE], true);
    }

    public function isObjective(): bool
    {
        return self::isObjectiveType($this->type);
    }

    /** @return list<int> */
    public function correctOptionIds(): array
    {
        return $this->options->where('is_correct', true)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function correctLetters(): string
    {
        return $this->options->values()->filter(fn ($o) => $o->is_correct)->keys()
            ->map(fn ($i) => self::LETTERS[$i] ?? '?')->join(', ');
    }

    public function hasAnswerKey(): bool
    {
        return $this->isObjective()
            ? count($this->correctOptionIds()) > 0
            : trim(strip_tags((string) ($this->expected_answer.$this->model_answer.$this->marking_scheme))) !== '';
    }

    /** Plain-text excerpt of the question body for lists. */
    public function excerpt(int $length = 140): string
    {
        return str(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>'], ' ', (string) $this->body))))
            ->squish()->limit($length)->toString();
    }
}
