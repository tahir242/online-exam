<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamRoom extends Model
{
    protected $fillable = ['exam_center_id', 'name', 'code', 'capacity', 'computer_seats', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function center(): BelongsTo
    {
        return $this->belongsTo(ExamCenter::class, 'exam_center_id')->withTrashed();
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(ExamRegistration::class);
    }

    public function label(): string
    {
        return ($this->center?->name ? $this->center->name.' / ' : '').$this->name;
    }
}
