<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks suggested by an AI provider for one answer. A suggestion never changes a score: an examiner
 * saves the marks, and the suggestion then records whether they were accepted or changed.
 */
class AiMarkSuggestion extends Model
{
    use HasFactory;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_CHANGED = 'changed';

    public const STATUS_DISMISSED = 'dismissed';

    /** Below this the suggestion is shown as needing particular attention. */
    public const LOW_CONFIDENCE = 0.6;

    /** Highest confidence kept when the marks are not supported by the answer. */
    public const UNSUPPORTED_CONFIDENCE = 0.3;

    protected $fillable = ['attempt_question_id', 'ai_provider_id', 'model', 'status', 'answer_hash', 'suggested_marks',
        'confidence', 'rationale', 'criteria', 'input_tokens', 'output_tokens', 'error', 'requested_by', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['suggested_marks' => 'decimal:2', 'confidence' => 'float', 'criteria' => 'array', 'reviewed_at' => 'datetime'];

    public function attemptQuestion(): BelongsTo
    {
        return $this->belongsTo(AttemptQuestion::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_PROCESSING], true);
    }

    /** Started, but for longer than a provider call can take (the worker died). */
    public function isStalled(): bool
    {
        return $this->status === self::STATUS_PROCESSING
            && $this->updated_at->lt(now()->subSeconds(($this->provider?->timeout_seconds ?? 600) + 120));
    }

    /**
     * Whether marks were given without words from the answer to support them, or do not add up.
     *
     * @param  list<array{awarded: ?float, evidence?: ?string}>  $criteria
     */
    public static function unsupported(array $criteria, float $marks): bool
    {
        return collect($criteria)->contains(fn (array $c): bool => $c['awarded'] > 0 && empty($c['evidence']))
            || abs(collect($criteria)->sum('awarded') - $marks) > 0.01;
    }

    /** Whether the suggestion was made for the answer as it is now (an attempt can be re-opened). */
    public function matches(AttemptQuestion $answer): bool
    {
        return hash_equals($this->answer_hash, self::hashOf($answer));
    }

    public static function hashOf(AttemptQuestion $answer): string
    {
        return hash('sha256', (string) $answer->answer_text);
    }
}
