<?php

use App\Jobs\EvaluateAttemptJob;
use App\Models\CameraSnapshot;
use App\Models\ExamAttempt;
use App\Services\Exam\ExamDeliveryService;
use App\Services\Exam\ResultService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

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

Artisan::command('exams:prune-camera-evidence', function () {
    // Evidence photos are kept for the retention period after the examination ends; a photo confirmed
    // into an incident stays with that incident (and is pruned once the incident itself is deleted).
    $days = max(1, (int) config('examination.exam.camera_evidence_days', 30));
    $deleted = 0;
    CameraSnapshot::whereNotNull('path')
        ->where(fn ($q) => $q->where('review', '!=', 'confirmed')->orWhereNull('exam_incident_id'))
        ->whereHas('exam', fn ($q) => $q->where('ends_at', '<', now()->subDays($days)))
        ->chunkById(200, function ($snapshots) use (&$deleted) {
            foreach ($snapshots as $snapshot) {
                $snapshot->deleteImage();
                $deleted++;
            }
        });
    // Files left behind when an examination or attempt was deleted (database cascades skip model events).
    $disk = Storage::disk(CameraSnapshot::DISK);
    $known = CameraSnapshot::whereNotNull('path')->pluck('path')->flip();
    foreach ($disk->allFiles('camera-evidence') as $file) {
        if (! $known->has($file)) {
            $disk->delete($file);
            $deleted++;
        }
    }
    $this->info("Camera evidence photos deleted: {$deleted}");
})->purpose('Delete camera evidence photos past their retention period');

Schedule::command('exams:finalize')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('exams:prune-camera-evidence')->dailyAt('02:30')->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('auth:clear-resets')->hourly();
