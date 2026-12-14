<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A group, batch or cohort of students, optionally scoped to a course and academic session. */
class StudentGroup extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'code', 'course_id', 'academic_session_id', 'capacity', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function label(): string
    {
        return $this->name.($this->academicSession ? ' ('.$this->academicSession->name.')' : '');
    }
}
