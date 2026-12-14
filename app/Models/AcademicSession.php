<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An academic period (year, term or intake). */
class AcademicSession extends Model
{
    public const STATUSES = ['planned' => 'Planned', 'active' => 'Active', 'closed' => 'Closed'];

    protected $fillable = ['name', 'code', 'starts_on', 'ends_on', 'is_current', 'status'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'is_current' => 'boolean'];

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(StudentGroup::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public static function current(): ?self
    {
        return static::where('is_current', true)->first();
    }
}
