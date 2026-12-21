<?php

namespace App\Jobs;

use App\Models\AiPaperDraft;
use App\Services\Ai\PaperDraftService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GeneratePaperDraftJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public bool $failOnTimeout = true;

    /** More than one, because the queue hands a long job out again after retry_after; that run ends at once. */
    public int $tries = 50;

    public int $maxExceptions = 1;

    public function __construct(public int $draftId) {}

    public function handle(PaperDraftService $drafts): void
    {
        $drafts->generate($this->draftId);
    }

    public function failed(Throwable $e): void
    {
        app(PaperDraftService::class)->finish($this->draftId, AiPaperDraft::STATUS_FAILED, 'Generation stopped unexpectedly. See the application log.');
    }
}
