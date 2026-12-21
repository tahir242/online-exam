<?php

namespace App\Jobs;

use App\Services\Ai\MarkingAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SuggestMarksJob implements ShouldQueue
{
    use Queueable;

    /** Above the longest provider timeout (600 seconds). */
    public int $timeout = 660;

    public bool $failOnTimeout = true;

    /** More than one, because the queue hands a long job out again after retry_after; that run ends at once. */
    public int $tries = 10;

    public int $maxExceptions = 1;

    public function __construct(public int $suggestionId) {}

    public function handle(MarkingAssistant $assistant): void
    {
        $assistant->suggest($this->suggestionId);
    }

    public function failed(Throwable $e): void
    {
        app(MarkingAssistant::class)->fail($this->suggestionId, 'The suggestion stopped unexpectedly. See the application log.');
    }
}
