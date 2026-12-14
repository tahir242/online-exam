<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Student details kept apart from the sign-in account. */
class StudentProfileController extends Controller
{
    public function update(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        abort_unless($user->isStudent(), 404);
        $profile = $user->profile ?? new StudentProfile(['user_id' => $user->id]);
        $data = $request->validate([
            'registration_no' => ['nullable', 'string', 'max:50', Rule::unique('student_profiles', 'registration_no')->ignore($profile->id)],
            'gender' => ['nullable', Rule::in(array_keys(StudentProfile::GENDERS))],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'national_id' => ['nullable', 'string', 'max:50'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $old = $profile->only(array_keys($data));
        $profile->fill($data)->save();
        [$o, $n] = AuditLogger::diff($old, $profile->only(array_keys($data)));
        // Personal identifiers are recorded as "changed" without their values.
        foreach (['national_id', 'date_of_birth', 'address', 'guardian_phone'] as $sensitive) {
            if (array_key_exists($sensitive, $n)) {
                [$o[$sensitive], $n[$sensitive]] = ['…', 'changed'];
            }
        }
        if ($n) {
            $audit->log('student_profile.updated', $user, $o, $n);
        }

        return back()->with('success', 'Student profile saved.');
    }
}
