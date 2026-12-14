<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Creates the first super administrator. No credentials are stored in code. */
class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {--username=} {--name=} {--email=} {--generate-password : Generate a random password and print it once}';

    protected $description = 'Create a super administrator account';

    public function handle(UserService $users): int
    {
        $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $username = $this->option('username') ?: text('Username', required: true, validate: fn ($v) => User::where('username', $v)->exists() ? 'Username already exists.' : null);
        $name = $this->option('name') ?: text('Full name', default: 'System Administrator', required: true);
        $email = $this->option('email') ?: text('E-mail (optional)', validate: fn ($v) => $v && ! filter_var($v, FILTER_VALIDATE_EMAIL) ? 'Invalid e-mail.' : null);
        $generated = $this->option('generate-password') || ! $this->input->isInteractive();
        $plain = $generated ? Str::password(16, symbols: false) : password('Password (min 8, letters and numbers)', required: true);

        $v = Validator::make(compact('username', 'email') + ['password' => $plain], [
            'username' => ['required', 'regex:/^[A-Za-z0-9._@-]{3,100}$/', 'unique:users,username'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'password' => [Password::min(8)->letters()->numbers()],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $user = $users->create(['name' => $name, 'username' => $username, 'email' => $email ?: null, 'password' => $plain, 'is_active' => true,
            'must_change_password' => $generated], User::ROLE_SUPER_ADMIN);
        $this->info("Super administrator '{$user->username}' created.");
        if ($generated) {
            $this->warn('Temporary password (shown once, must be changed at first sign-in): '.$plain);
        }

        return self::SUCCESS;
    }
}
