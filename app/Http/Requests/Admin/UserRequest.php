<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target ? $this->user()->can('update', $target) : $this->user()->can('create', User::class);
    }

    /**
     * Roles the current user may give to $target: those below the actor's rank (see Permissions),
     * plus the target's current role so an unchanged role is always accepted. Nobody except a
     * super administrator can change their own role.
     */
    public static function assignableRoles(User $actor, ?User $target = null): array
    {
        $labels = Permissions::roleLabels();
        $current = $target?->exists ? $target->getRoleNames()->first() : null;
        if ($target?->exists && $target->id === $actor->id && ! $actor->isSuperAdmin()) {
            return $current ? [$current => $labels[$current] ?? $current] : [];
        }
        $roles = Permissions::assignableRoles($actor);
        if ($current && ! isset($roles[$current])) {
            $roles = [$current => $labels[$current] ?? $current] + $roles;
        }

        return $roles;
    }

    public function rules(): array
    {
        $target = $this->route('user');
        $id = $target?->id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[A-Za-z0-9._@-]+$/', Rule::unique('users', 'username')->ignore($id)],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')->ignore($id)],
            'role' => ['required', Rule::in(array_keys(self::assignableRoles($this->user(), $target)))],
            'password' => ['nullable', 'confirmed', Password::min(8)->letters()->numbers()],
            'must_change_password' => ['boolean'],
            'phone' => ['nullable', 'string', 'max:30'],
            // Optional on creation: the student's registration number (more details are kept in the student profile).
            'registration_no' => [$id ? 'exclude' : 'nullable', 'string', 'max:50', Rule::unique('student_profiles', 'registration_no')],
            'is_active' => ['boolean'],
            'send_welcome' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => 'Use letters, numbers, dot, dash, underscore or @ only.',
            'role.in' => 'You cannot give this role. Ask an administrator, or a super administrator to change your own role.',
        ];
    }

    public function userData(): array
    {
        $data = $this->safe()->except(['role', 'send_welcome', 'password_confirmation', 'registration_no']);
        $data['user_type'] = $this->validated('role') === User::ROLE_STUDENT ? User::TYPE_STUDENT : User::TYPE_STAFF;
        if ($this->route('user') && $this->route('user')->id === $this->user()->id) {
            unset($data['is_active']); // cannot deactivate yourself
        }

        return $data;
    }
}
