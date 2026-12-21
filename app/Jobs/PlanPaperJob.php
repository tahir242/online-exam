<?php

namespace App\Jobs;

use App\Services\Ai\PaperPlanner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class PlanPaperJob implements ShouldQueue
{
    use Queueable;

    /** Above the longest provider timeout (600 seconds). */
    public int $timeout = 660;

    public bool $failOnTimeout = true;

    /** More than one, because the queue hands a long job out again after retry_after; that run ends at once. */
    public int $tries = 10;

    public int $maxExceptions = 1;

    public function __construct(public string $planId, public int $providerId, public string $instructions) {}

    public function handle(PaperPlanner $planner): void
    {
        $planner->run($this->planId, $this->providerId, $this->instructions);
    }

    public function failed(Throwable $e): void
    {
        app(PaperPlanner::class)->fail($this->planId, 'Reading the instructions stopped unexpectedly. See the application log.');
    }
}
