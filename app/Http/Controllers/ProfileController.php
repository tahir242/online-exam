<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'layout' => $request->user()->isStudent() ? 'student' : 'app',
        ]);
    }

    /** Users may update their contact details; identity fields are managed by administrators. */
    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);
        if ($user->oidc_subject && ($data['email'] ?? null) !== $user->email) {
            unset($data['email']); // e-mail comes from the identity provider
        }
        $old = $user->only(array_keys($data));
        $user->update($data);
        [$o, $n] = AuditLogger::diff($old, $user->only(array_keys($data)));
        if ($n) {
            $audit->log('profile.updated', $user, $o, $n);
        }

        return back()->with('success', 'Profile saved.');
    }

    public function password(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => [$user->must_change_password ? 'nullable' : 'required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ]);
        if (! $user->must_change_password && ! Hash::check($data['current_password'] ?? '', (string) $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is not correct.']);
        }
        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        Auth::logoutOtherDevices($data['password']);
        $request->session()->regenerate();
        $audit->log('profile.password_changed', $user);

        return redirect()->route($user->homeRoute())->with('success', 'Password changed.');
    }
}
