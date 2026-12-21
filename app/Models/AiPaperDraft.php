<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Questions generated from a prompt and a paper structure. Nothing reaches a paper until a person
 * reviews the questions and adds them; the paper then follows the normal draft → review → approval.
 */
class AiPaperDraft extends Model
{
    use HasFactory;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_DISCARDED = 'discarded';

    /** status => [badge class, label] */
    public const STATUSES = [
        self::STATUS_QUEUED => ['badge-gray', 'Waiting'], self::STATUS_PROCESSING => ['badge-blue', 'Generating'],
        self::STATUS_READY => ['badge-amber', 'Ready for review'], self::STATUS_FAILED => ['badge-red', 'Stopped'],
        self::STATUS_APPLIED => ['badge-green', 'Added to paper'], self::STATUS_DISCARDED => ['badge-slate', 'Discarded'],
    ];

    protected $fillable = ['user_id', 'paper_id', 'ai_provider_id', 'model', 'status', 'prompt', 'parameters', 'questions',
        'question_count', 'input_tokens', 'output_tokens', 'error', 'completed_at'];

    protected $casts = ['parameters' => 'array', 'questions' => 'array', 'completed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class)->withTrashed();
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_PROCESSING], true);
    }

    /** Generating, but without progress for longer than a provider call can take (the worker died). */
    public function isStalled(): bool
    {
        return $this->status === self::STATUS_PROCESSING
            && $this->updated_at->lt(now()->subSeconds(($this->provider?->timeout_seconds ?? 600) + 120));
    }

    /** Whether generation can be started again for the questions that are still missing. */
    public function canContinue(): bool
    {
        return $this->status === self::STATUS_FAILED || $this->isStalled()
            || ($this->status === self::STATUS_READY && count($this->questions ?? []) < $this->question_count);
    }
}
