<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A physical location used for on-site examinations. */
class ExamCenter extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'address', 'city', 'contact_name', 'contact_phone', 'contact_email', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function rooms(): HasMany
    {
        return $this->hasMany(ExamRoom::class)->orderBy('name');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'exam_center_staff')->withPivot('role')->withTimestamps();
    }

    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_venues')->withTimestamps();
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ExamRegistration::class);
    }
}
