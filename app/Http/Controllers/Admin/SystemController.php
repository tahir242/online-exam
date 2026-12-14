<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use App\Services\MailService;
use App\Services\RedisDiagnostics;
use App\Services\SettingsService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * System health and a strictly allow-listed set of maintenance commands. There is no free-form
 * command input: only the keys below can run, with fixed arguments, and every run is audited.
 */
class SystemController extends Controller
{
    /** key => [artisan command, fixed arguments, description, dangerous] */
    public const COMMANDS = [
        'optimize-clear' => ['optimize:clear', [], 'Clear all caches (config, routes, views, events, application cache)', false],
        'optimize' => ['optimize', [], 'Cache configuration, routes and views for production speed', false],
        'cache-clear' => ['cache:clear', [], 'Clear the application cache (settings are reloaded from the database)', false],
        'view-clear' => ['view:clear', [], 'Clear compiled Blade views', false],
        'config-clear' => ['config:clear', [], 'Clear the configuration cache', false],
        'route-clear' => ['route:clear', [], 'Clear the route cache', false],
        'queue-restart' => ['queue:restart', [], 'Ask queue workers to restart after finishing their current job', false],
        'queue-retry' => ['queue:retry', ['id' => ['all']], 'Retry all failed queue jobs', false],
        'queue-flush' => ['queue:flush', [], 'Delete all failed queue jobs', true],
        'exams-finalize' => ['exams:finalize', [], 'Auto-submit expired attempts, evaluate pending attempts and publish scheduled results now', false],
        'storage-link' => ['storage:link', [], 'Create the public storage link', false],
        'migrate-status' => ['migrate:status', [], 'Show which database migrations have run', false],
        'migrate' => ['migrate', ['--force' => true], 'Run pending database migrations (take a backup first)', true],
        'schedule-list' => ['schedule:list', [], 'List scheduled tasks', false],
        'about' => ['about', [], 'Show application environment information', false],
    ];

    public function health(SettingsService $settings, RedisDiagnostics $redis, MailService $mail): View
    {
        $checks = [];
        $add = function (string $group, string $label, ?bool $ok, string $detail) use (&$checks) {
            $checks[$group][] = compact('label', 'ok', 'detail');
        };

        try {
            $version = DB::selectOne('select version() as v')->v;
            $add('Database', 'Connection', true, config('database.default').' · '.$version);
            $pending = $this->pendingMigrations();
            $add('Database', 'Migrations', $pending === 0, $pending === 0 ? 'Up to date' : "{$pending} pending migration(s)");
            $add('Database', 'Size', null, number_format((float) DB::selectOne('select sum(data_length + index_length)/1048576 as mb from information_schema.tables where table_schema = database()')->mb, 1).' MB');
        } catch (Throwable $e) {
            $add('Database', 'Connection', false, Str::limit($e->getMessage(), 200));
        }

        try {
            Cache::put('health.check', 'ok', 10);
            $add('Cache & queue', 'Cache', Cache::get('health.check') === 'ok', 'Driver: '.config('cache.default'));
        } catch (Throwable $e) {
            $add('Cache & queue', 'Cache', false, Str::limit($e->getMessage(), 200));
        }
        $add('Cache & queue', 'Session driver', null, config('session.driver').' · lifetime '.config('session.lifetime').' min');
        $queue = config('queue.default');
        $jobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $oldest = Schema::hasTable('jobs') ? DB::table('jobs')->min('created_at') : null;
        $stale = $oldest && Carbon::createFromTimestamp($oldest)->lt(now()->subMinutes(5));
        $add('Cache & queue', 'Queue', $queue === 'sync' ? null : ! $stale, "Driver: {$queue} · {$jobs} waiting".($stale ? ' · oldest job is over 5 minutes old – is a queue worker running?' : ''));
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $add('Cache & queue', 'Failed jobs', $failed === 0, $failed ? "{$failed} failed job(s) – see Commands to retry" : 'None');
        $last = Cache::get('scheduler.last_run');
        $add('Cache & queue', 'Scheduler', $last && Carbon::parse($last)->gt(now()->subMinutes(3)),
            $last ? 'Last run '.Carbon::parse($last)->diffForHumans() : 'Never ran – configure the scheduler (see deployment guide)');

        $r = $settings->group('redis');
        if ($r['use_for_cache'] || $r['use_for_queue'] || $r['use_for_session']) {
            $res = $redis->test($r);
            $add('Services', 'Redis', $res['ok'], $res['message']);
        } else {
            $add('Services', 'Redis', null, 'Not in use (database drivers)');
        }
        $add('Services', 'E-mail', $mail->isEnabled() ? true : null, $mail->isEnabled() ? 'SMTP '.$settings->get('mail.host') : 'Disabled – password reset e-mails are not sent');
        $add('Services', 'Single sign-on', $settings->get('oidc.enabled') ? true : null, $settings->get('oidc.enabled') ? 'Enabled · '.$settings->get('oidc.issuer') : 'Disabled');

        $add('Server', 'PHP', version_compare(PHP_VERSION, '8.3.0', '>='), PHP_VERSION.' · '.php_sapi_name().' · memory_limit '.ini_get('memory_limit'));
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'zip', 'xml', 'intl', 'fileinfo', 'gd'] as $ext) {
            if (! extension_loaded($ext)) {
                $add('Server', 'Extension '.$ext, false, 'Not loaded');
            }
        }
        $add('Server', 'Environment', ! config('app.debug') || app()->environment('local'), app()->environment().(config('app.debug') ? ' · DEBUG ON (turn off in production)' : ''));
        $writable = is_writable(storage_path()) && is_writable(base_path('bootstrap/cache'));
        $add('Server', 'Storage writable', $writable, $writable ? storage_path() : 'storage/ or bootstrap/cache is not writable');
        $free = @disk_free_space(storage_path());
        $add('Server', 'Free disk space', $free === false ? null : $free > 2 * 1024 ** 3, $free === false ? 'Unknown' : number_format($free / 1024 ** 3, 1).' GB');
        $logSize = collect(glob(storage_path('logs/*.log')) ?: [])->sum(fn ($f) => filesize($f));
        $add('Server', 'Log files', $logSize < 1024 ** 3, number_format($logSize / 1048576, 1).' MB in storage/logs');
        $add('Server', 'Server time', null, now()->toIso8601String().' UTC · display zone '.Format::tz());

        return view('admin.system.health', ['checks' => $checks]);
    }

    private function pendingMigrations(): int
    {
        $files = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f, '.php'));
        $ran = DB::table('migrations')->pluck('migration');

        return $files->diff($ran)->count();
    }

    public function commands(): View
    {
        return view('admin.system.commands', [
            'commands' => self::COMMANDS,
            'history' => AuditLog::with('user:id,name')->where('event', 'system.command')->latest('id')->take(15)->get(),
        ]);
    }

    public function run(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'command' => ['required', 'string', 'in:'.implode(',', array_keys(self::COMMANDS))],
            'confirm' => ['required', 'string'],
        ]);
        if ($data['confirm'] !== $data['command']) {
            return back()->with('error', 'Type the command key exactly to confirm.');
        }
        [$artisan, $args, $description] = self::COMMANDS[$data['command']];
        $started = microtime(true);
        try {
            $exit = Artisan::call($artisan, $args);
            $output = Artisan::output();
        } catch (Throwable $e) {
            $exit = 1;
            $output = $e->getMessage();
        }
        $ms = (int) ((microtime(true) - $started) * 1000);
        $output = Str::limit(preg_replace('/\e\[[\d;]*m/', '', (string) $output), 20000);
        $audit->log('system.command', null, [], ['command' => $artisan, 'exit' => $exit, 'ms' => $ms], $description);
        Log::info('Artisan command run from the web console', ['command' => $artisan, 'user' => $request->user()->id, 'exit' => $exit]);

        return back()->with($exit === 0 ? 'success' : 'error', "php artisan {$artisan} finished with exit code {$exit} in {$ms} ms.")
            ->with('command_output', $output);
    }
}
