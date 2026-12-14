<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttemptActivityEvent extends Model
{
    public const UPDATED_AT = null;

    public const VIOLATION_TYPES = ['tab_hidden', 'window_blur', 'fullscreen_exit'];

    public const LABELS = [
        'tab_hidden' => 'Switched tab / minimised', 'window_blur' => 'Left exam window',
        'fullscreen_exit' => 'Exited full screen', 'reconnected' => 'Reconnected', 'warning_shown' => 'Warning shown',
        'started' => 'Started exam', 'resumed' => 'Resumed exam', 'submitted' => 'Submitted', 'time_extended' => 'Extra time given', 'terminated' => 'Ended by invigilator',
        'offline' => 'Went offline', 'fullscreen_enter' => 'Entered full screen',
    ];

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
}
