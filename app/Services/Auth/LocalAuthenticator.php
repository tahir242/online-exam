<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Hash;

/** Verifies local (username or email + password) credentials. Hashes are upgraded when the cost changes. */
class LocalAuthenticator
{
    public function __construct(private AuditLogger $audit) {}

    public function findUser(string $login): ?User
    {
        $login = trim($login);

        return User::query()
            ->where(fn ($q) => $q->where('username', $login)->orWhere('email', $login))
            ->first();
    }

    public function verify(User $user, string $password): bool
    {
        if ($user->password && Hash::check($password, $user->password)) {
            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => $password])->saveQuietly();
            }

            return true;
        }

        return false;
    }

    public function fail(?User $user, string $login): void
    {
        event(new Failed('web', $user, ['login' => $login]));
    }
}
