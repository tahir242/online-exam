<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Student-specific details of a user account (one per student). */
class StudentProfile extends Model
{
    public const GENDERS = ['female' => 'Female', 'male' => 'Male', 'other' => 'Other'];

    protected $fillable = ['user_id', 'registration_no', 'gender', 'date_of_birth', 'guardian_name', 'guardian_phone',
        'national_id', 'address', 'notes'];

    protected $casts = ['date_of_birth' => 'date'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
