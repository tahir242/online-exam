<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permissions;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('users.view');
    }

    public function create(User $user): bool
    {
        return $user->can('users.manage');
    }

    /**
     * Staff may change their own details, and accounts below their own rank (peers too with
     * roles.manage). This stops, for example, a coordinator resetting an administrator's password.
     */
    public function update(User $user, User $model): bool
    {
        if (! $user->can('users.manage')) {
            return false;
        }

        return $user->id === $model->id || Permissions::canManageUser($user, $model);
    }

    public function toggle(User $user, User $model): bool
    {
        return $user->id !== $model->id && $this->update($user, $model);
    }
}
