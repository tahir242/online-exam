<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DatabaseErrors;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

use function Laravel\Prompts\confirm;

/**
 * First-run installer. It checks the environment, migrates the database, creates the roles and
 * the first super administrator. It never drops data, and it refuses to create another
 * administrator once one exists (use app:create-admin for that, deliberately).
 */
class Install extends Command
{
    protected $signature = 'app:install
        {--username= : Username of the first super administrator}
        {--name= : Full name of the first super administrator}
        {--email= : E-mail of the first super administrator}
        {--demo : Also load demonstration data (refused in production)}';

    protected $description = 'Check the environment, migrate the database and create the first super administrator';

    public function handle(): int
    {
        $this->components->info('Checking the environment');
        $problems = $this->checks();
        if ($problems) {
            foreach ($problems as $p) {
                $this->components->error($p);
            }

            return self::FAILURE;
        }

        $this->components->task('Running database migrations', fn () => $this->callSilently('migrate', ['--force' => true]) === 0);

        if (User::whereRelation('roles', 'name', User::ROLE_SUPER_ADMIN)->exists()) { // role() throws before the roles exist
            $this->components->warn('A super administrator already exists; no account was created. Use "php artisan app:create-admin" to add another.');
        } else {
            $this->components->info('Create the first super administrator');
            $status = $this->call('app:create-admin', array_filter([
                '--username' => $this->option('username'), '--name' => $this->option('name'), '--email' => $this->option('email'),
            ]));
            if ($status !== self::SUCCESS) {
                return $status;
            }
        }

        if ($this->option('demo')) {
            if (app()->isProduction()) {
                $this->components->error('Demonstration data is never loaded in production.');
            } elseif (! $this->input->isInteractive() || confirm('Load demonstration users, papers and examinations?', false)) {
                $this->components->task('Loading demonstration data', fn () => $this->callSilently('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]) === 0);
            }
        }

        $this->components->task('Caching configuration for speed', fn () => ! app()->isProduction() || $this->callSilently('optimize') === 0);
        $this->newLine();
        $this->components->info('Installation complete. Sign in at '.config('app.url'));
        $this->line('  Next: schedule "php artisan schedule:run" every minute and keep "php artisan queue:work" running (see docs/deployment.md).');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function checks(): array
    {
        $problems = [];
        foreach (['8.3.0' => PHP_VERSION] as $min => $have) {
            version_compare($have, $min, '>=') || $problems[] = "PHP {$min} or newer is required (found {$have}).";
        }
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'gd', 'zip', 'xml', 'fileinfo', 'intl'] as $ext) {
            extension_loaded($ext) || $problems[] = "The PHP extension \"{$ext}\" is not loaded.";
        }
        config('app.key') || $problems[] = 'APP_KEY is empty. Run "php artisan key:generate" first.';
        if (app()->isProduction() && config('app.debug')) {
            $problems[] = 'APP_DEBUG must be false in production: debug pages reveal configuration and data.';
        }
        foreach ([storage_path('app'), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')] as $dir) {
            is_writable($dir) || $problems[] = "The directory {$dir} is not writable by PHP.";
        }
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $problems[] = DatabaseErrors::isConnectionFailure($e)
                ? 'Cannot connect to the database. Check DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env.'
                : 'Database error: '.$e->getMessage();
        }

        return $problems;
    }
}
