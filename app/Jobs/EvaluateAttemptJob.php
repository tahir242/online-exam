<?php

namespace App\Jobs;

use App\Models\ExamAttempt;
use App\Services\Exam\ResultService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EvaluateAttemptJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 120;

    public function __construct(public int $attemptId) {}

    public function uniqueId(): string
    {
        return (string) $this->attemptId;
    }

    public function handle(ResultService $results): void
    {
        $attempt = ExamAttempt::find($this->attemptId);
        if ($attempt) {
            $results->evaluate($attempt);
        }
    }
}
