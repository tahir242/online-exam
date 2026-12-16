<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AttemptActivityEvent extends Model
{
    public const UPDATED_AT = null;

    public const VIOLATION_TYPES = ['tab_hidden', 'window_blur', 'fullscreen_exit'];

    /**
     * Reported by on-device camera monitoring. By default they are shown to invigilators only. An
     * examination may make its camera alerts count as violations (camera_counts_as_violation) and/or
     * submit an attempt after a number of camera alerts (camera_max_alerts); see ExamDeliveryService.
     */
    public const CAMERA_TYPES = ['camera_on', 'camera_unavailable', 'camera_no_face', 'camera_multiple_faces', 'camera_looking_away', 'camera_object', 'camera_restored'];

    /** Camera events that describe a problem to look at (the others restore the normal state). */
    public const CAMERA_ALERTS = ['camera_unavailable', 'camera_no_face', 'camera_multiple_faces', 'camera_looking_away', 'camera_object'];

    /**
     * Camera alerts that the camera policy may count (violations, alert limit). Camera off is not one of
     * them: an examination that counts alerts requires a working camera and pauses while it is off.
     */
    public const CAMERA_COUNTED = ['camera_no_face', 'camera_multiple_faces', 'camera_looking_away', 'camera_object'];

    /** Camera alerts for which an evidence photo may be saved (camera_unavailable has no picture). */
    public const CAMERA_EVIDENCE = ['camera_no_face', 'camera_multiple_faces', 'camera_looking_away', 'camera_object'];

    /** Directions of a camera_looking_away alert, relative to the candidate's usual head position. */
    public const LOOKING_DIRECTIONS = ['sideways' => 'to the side', 'down' => 'down', 'up' => 'up'];

    /** Objects the camera monitor may report (COCO labels of the bundled detector). */
    public const CAMERA_OBJECTS = ['cell phone' => 'phone', 'book' => 'book', 'laptop' => 'laptop'];

    public const LABELS = [
        'tab_hidden' => 'Switched tab / minimised', 'window_blur' => 'Left exam window',
        'fullscreen_exit' => 'Exited full screen', 'reconnected' => 'Reconnected', 'warning_shown' => 'Warning shown',
        'started' => 'Started exam', 'resumed' => 'Resumed exam', 'submitted' => 'Submitted', 'time_extended' => 'Extra time given', 'reopened' => 'Reopened by invigilator', 'terminated' => 'Ended by invigilator',
        'offline' => 'Went offline', 'fullscreen_enter' => 'Entered full screen',
        'camera_on' => 'Camera on', 'camera_unavailable' => 'Camera off or unavailable', 'camera_no_face' => 'No face in camera view',
        'camera_multiple_faces' => 'More than one face in view', 'camera_looking_away' => 'Looking away from the screen', 'camera_object' => 'Object seen by camera', 'camera_restored' => 'Camera view normal again',
    ];

    /** Readable label, including the object for camera_object and the direction for camera_looking_away events. */
    public function label(): string
    {
        $label = self::LABELS[$this->type] ?? $this->type;
        if ($this->type === 'camera_object' && ($object = self::CAMERA_OBJECTS[$this->meta['label'] ?? ''] ?? null)) {
            return ucfirst($object).' seen by camera';
        }
        if ($this->type === 'camera_looking_away' && ($direction = self::LOOKING_DIRECTIONS[$this->meta['direction'] ?? ''] ?? null)) {
            return 'Looking away from the screen ('.$direction.')';
        }

        return $label;
    }

    protected $fillable = ['exam_attempt_id', 'exam_id', 'user_id', 'type', 'sequence', 'meta', 'client_time'];

    protected $casts = ['meta' => 'array', 'client_time' => 'datetime', 'created_at' => 'datetime'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function snapshot(): HasOne
    {
        return $this->hasOne(CameraSnapshot::class);
    }
}
