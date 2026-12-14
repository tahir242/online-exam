<?php

use App\Jobs\EvaluateAttemptJob;
use App\Models\ExamAttempt;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ResultService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
 * Examination housekeeping. Requires the scheduler: `php artisan schedule:work` (dev) or a
 * Windows Task / cron entry running `php artisan schedule:run` every minute (see deployment docs).
 */
Artisan::command('exams:finalize', function (ExamDeliveryService $delivery, ResultService $results) {
    $submitted = $delivery->finalizeExpired();
    // Safety net: evaluate finished attempts whose evaluation job never ran.
    $stragglers = ExamAttempt::where('status', '!=', 'in_progress')->whereNull('evaluated_at')->limit(500)->pluck('id');
    foreach ($stragglers as $id) {
        EvaluateAttemptJob::dispatch($id);
    }
    $published = $results->publishScheduled();
    // Heartbeat shown on the System health page.
    Cache::forever('scheduler.last_run', now()->toIso8601String());
    $this->info("Auto-submitted: {$submitted}, queued evaluations: {$stragglers->count()}, published: {$published}");
})->purpose('Auto-submit expired attempts, evaluate stragglers and publish scheduled results');

Schedule::command('exams:finalize')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('auth:clear-resets')->hourly();
