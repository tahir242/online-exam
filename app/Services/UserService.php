<?php

namespace App\Services;

use App\Jobs\SendMailJob;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Account lifecycle shared by the user screens and the Excel importer. */
class UserService
{
    public function __construct(private AuditLogger $audit, private MailService $mail) {}

    public function create(array $data, string $role, ?User $by = null, bool $welcome = false, ?string $registrationNo = null): User
    {
        $data['user_type'] ??= $role === User::ROLE_STUDENT ? User::TYPE_STUDENT : User::TYPE_STAFF;
        $plain = $data['password'] ?? null;
        $data['password'] = $plain ?: Str::password(32);
        $data['must_change_password'] = (bool) ($data['must_change_password'] ?? false);
        $user = User::create($data);
        $user->syncRoles([$role]);
        if ($user->user_type === User::TYPE_STUDENT) {
            $user->profile()->create(['registration_no' => $registrationNo ?: null]);
        }
        $this->audit->log('user.created', $user, [], ['username' => $user->username, 'role' => $role], null, $by?->id);
        if ($welcome) {
            $this->sendWelcome($user, ! $plain);
        }

        return $user;
    }

    public function update(User $user, array $data, ?string $role, ?User $by = null): User
    {
        if (array_key_exists('password', $data) && ! $data['password']) {
            unset($data['password']);
        }
        $old = $user->only(array_keys($data));
        $user->fill($data)->save();
        $oldRole = $user->getRoleNames()->first();
        if ($role && $role !== $oldRole) {
            $user->syncRoles([$role]);
            if ($user->user_type === User::TYPE_STUDENT && ! $user->profile()->exists()) {
                $user->profile()->create([]);
            }
        }
        $new = $user->only(array_keys($data));
        if ($role) {
            [$old['role'], $new['role']] = [$oldRole, $role];
        }
        [$o, $n] = AuditLogger::diff($old, $new);
        if ($n) {
            $this->audit->log('user.updated', $user, $o, $n, null, $by?->id);
        }

        return $user;
    }

    /** Welcome e-mail; includes a set-password link when no password was given. */
    public function sendWelcome(User $user, bool $withResetLink = true): bool
    {
        if (! $user->email || ! $this->mail->isEnabled()) {
            return false;
        }
        [$subject, $body] = $this->mail->template('account_created', [
            'name' => $user->name, 'username' => $user->username, 'url' => route('login'),
        ]);
        if ($withResetLink) {
            $token = Password::broker()->createToken($user);
            $body .= "\n\nSet your password: ".route('password.reset', ['token' => $token, 'email' => $user->email]);
        }
        SendMailJob::dispatch($user->email, $subject, $body, $user->name)->afterCommit();

        return true;
    }

    /**
     * Reset a password by administrator. With e-mail available a reset link is sent; otherwise a
     * temporary password is generated, returned once for the administrator, and must be changed at next sign-in.
     *
     * @return array{method: string, password: ?string}
     */
    public function adminReset(User $user, User $by): array
    {
        if ($user->email && $this->mail->isEnabled()) {
            $user->sendPasswordResetNotification(Password::broker()->createToken($user));
            $this->audit->log('user.password_reset_link', $user, [], [], 'Reset link sent by administrator', $by->id);

            return ['method' => 'email', 'password' => null];
        }
        $temp = Str::password(12, symbols: false);
        $user->forceFill(['password' => $temp, 'must_change_password' => true])->save();
        $this->audit->log('user.password_reset_temporary', $user, [], [], 'Temporary password issued by administrator', $by->id);

        return ['method' => 'temporary', 'password' => $temp];
    }
}
