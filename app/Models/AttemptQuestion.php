<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One delivered question in an attempt: frozen marks/option order, the answer and its evaluation. */
class AttemptQuestion extends Model
{
    protected $fillable = ['exam_attempt_id', 'question_id', 'paper_section_id', 'position', 'option_order', 'marks',
        'negative_marks', 'selected_option_ids', 'answer_text', 'is_marked_for_review', 'answered_at', 'revision',
        'is_correct', 'awarded_marks', 'evaluated_by', 'evaluated_at', 'examiner_comment'];

    protected $casts = ['option_order' => 'array', 'selected_option_ids' => 'array', 'is_marked_for_review' => 'boolean',
        'answered_at' => 'datetime', 'is_correct' => 'boolean', 'evaluated_at' => 'datetime',
        'marks' => 'decimal:2', 'negative_marks' => 'decimal:2', 'awarded_marks' => 'decimal:2'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(PaperSection::class, 'paper_section_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(AnswerEvaluation::class);
    }

    /** The most recent AI suggestion for this answer, in any state. */
    public function aiSuggestion(): HasOne
    {
        return $this->hasOne(AiMarkSuggestion::class)->latestOfMany();
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by')->withTrashed();
    }

    public function isAnswered(): bool
    {
        return ! empty($this->selected_option_ids) || trim((string) $this->answer_text) !== '';
    }

    /**
     * Whether the answer counts towards the score. An answer the candidate left "marked for review"
     * (chosen but never saved) is not scored, as in the original examination rules.
     */
    public function isScorable(): bool
    {
        return $this->isAnswered() && ! $this->is_marked_for_review;
    }

    /** Answered but still marked for review when the examination ended: shown to staff, scored 0. */
    public function isUnsavedReview(): bool
    {
        return $this->isAnswered() && (bool) $this->is_marked_for_review;
    }
}
