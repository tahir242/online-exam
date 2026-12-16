<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One still photo saved as evidence when camera monitoring raised an alert (camera_evidence exams only).
 *
 * The image is stored on the private "local" disk and served only through an authorised route. It is
 * deleted when an invigilator dismisses the alert, and after the retention period unless it was
 * confirmed into an incident. The row stays as a record of what happened.
 */
class CameraSnapshot extends Model
{
    public const DISK = 'local';

    protected $fillable = ['exam_id', 'exam_attempt_id', 'attempt_activity_event_id', 'path', 'sha256', 'size',
        'review', 'reviewed_by', 'reviewed_at', 'exam_incident_id', 'deleted_image_at'];

    protected $casts = ['reviewed_at' => 'datetime', 'deleted_image_at' => 'datetime', 'size' => 'integer'];

    protected static function booted(): void
    {
        static::deleting(fn (CameraSnapshot $snapshot) => $snapshot->path && Storage::disk(self::DISK)->delete($snapshot->path));
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(AttemptActivityEvent::class, 'attempt_activity_event_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(ExamIncident::class, 'exam_incident_id');
    }

    /** Photos of an attempt whose image is still stored (dismissed or pruned ones no longer count toward the cap). */
    public static function storedFor(ExamAttempt $attempt): int
    {
        return static::where('exam_attempt_id', $attempt->id)->whereNotNull('path')->count();
    }

    public function hasImage(): bool
    {
        return $this->path !== null;
    }

    /** Remove the image file and keep the record. */
    public function deleteImage(): void
    {
        if ($this->path) {
            Storage::disk(self::DISK)->delete($this->path);
        }
        $this->forceFill(['path' => null, 'deleted_image_at' => now()])->save();
    }
}
