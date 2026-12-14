<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An examination paper. It owns its sections and questions directly.
 * Lifecycle: draft → under_review → approved (immutable) → archived. Changes after approval
 * require a new version (same code, version + 1).
 */
class Paper extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_REVIEW = 'under_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_REVIEW => 'Under review',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_ARCHIVED => 'Archived',
    ];

    public const STATUS_BADGES = [
        self::STATUS_DRAFT => 'badge-gray', self::STATUS_REVIEW => 'badge-amber',
        self::STATUS_APPROVED => 'badge-green', self::STATUS_ARCHIVED => 'badge-slate',
    ];

    protected $fillable = ['title', 'code', 'version', 'parent_id', 'course_id', 'description', 'instructions',
        'duration_minutes', 'total_marks', 'questions_per_candidate', 'shuffle_questions', 'shuffle_options', 'status',
        'review_comment', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'created_by', 'updated_by'];

    protected $casts = ['shuffle_questions' => 'boolean', 'shuffle_options' => 'boolean', 'total_marks' => 'decimal:2',
        'submitted_at' => 'datetime', 'approved_at' => 'datetime'];

    public function sections(): HasMany
    {
        return $this->hasMany(PaperSection::class)->orderBy('sort_order')->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('sort_order')->orderBy('id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);

        return $term === '' ? $q : $q->where(fn ($w) => $w->where('title', 'like', "%{$term}%")->orWhere('code', 'like', "{$term}%"));
    }

    /** Draft papers can be edited. Everything else is locked (review, approved, archived). */
    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT && ! $this->hasDeliveredAttempts();
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** True once any candidate has received questions from this paper. */
    public function hasDeliveredAttempts(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return $this->delivered ??= AttemptQuestion::whereIn('question_id', Question::select('id')->where('paper_id', $this->id))->exists();
    }

    private ?bool $delivered = null;

    public function displayCode(): string
    {
        return $this->code.' · v'.$this->version;
    }
}
