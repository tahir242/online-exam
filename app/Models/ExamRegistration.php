<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamRegistration extends Model
{
    public const STATUSES = ['pending' => 'Awaiting approval', 'approved' => 'Registered', 'cancelled' => 'Cancelled'];

    protected $fillable = ['exam_id', 'user_id', 'status', 'student_enrollment_id', 'exam_center_id', 'seat_no', 'exam_room_id', 'registered_by', 'approved_by',
        'approved_at', 'cancelled_at', 'cancel_reason'];

    protected $casts = ['approved_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(ExamCenter::class, 'exam_center_id')->withTrashed();
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ExamRoom::class, 'exam_room_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }
}
