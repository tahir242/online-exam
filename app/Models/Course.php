<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An academic course or program. Independent of examination papers and schedules. */
class Course extends Model
{
    use SoftDeletes;

    public const TYPES = ['program' => 'Program', 'course' => 'Course', 'module' => 'Module', 'short_course' => 'Short course'];

    protected $fillable = ['code', 'name', 'description', 'course_type', 'parent_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function program(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(StudentGroup::class);
    }

    public function papers(): HasMany
    {
        return $this->hasMany(Paper::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function label(): string
    {
        return $this->code.' – '.$this->name;
    }
}
