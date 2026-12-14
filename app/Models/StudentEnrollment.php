<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student's association with a course/program in an academic session, optionally within a group. */
class StudentEnrollment extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUSES = [
        'active' => 'Active', 'completed' => 'Completed', 'suspended' => 'Suspended',
        'withdrawn' => 'Withdrawn', 'transferred' => 'Transferred',
    ];

    protected $fillable = ['user_id', 'course_id', 'academic_session_id', 'student_group_id', 'enrollment_no', 'status',
        'enrolled_on', 'ended_on', 'notes', 'created_by'];

    protected $casts = ['enrolled_on' => 'date', 'ended_on' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(StudentGroup::class, 'student_group_id')->withTrashed();
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ExamRegistration::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ACTIVE);
    }

    public function label(): string
    {
        return trim(($this->course?->code ?? '').' · '.($this->academicSession?->name ?? '')
            .($this->group ? ' · '.$this->group->name : ''), ' ·');
    }
}
