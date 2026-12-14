<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\RuntimeConfigurator;
use App\Services\SettingsService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(AuditLogger::class);
    }

    public function boot(): void
    {
        // Apply DB-stored settings (mail, redis drivers, session lifetime, app name) to runtime config.
        if (! $this->app->runningUnitTests()) {
            app(RuntimeConfigurator::class)->apply();
        }

        Paginator::useTailwind();

        // Super administrators implicitly hold every *permission* (dotted names such as "users.manage").
        // Policy abilities (take, update, approve…) are still evaluated so that business rules —
        // attempt ownership, locked approved papers — apply to everyone.
        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.') && $user->hasRole(User::ROLE_SUPER_ADMIN) ? true : null);

        RateLimiter::for('login', function (Request $request) {
            $key = mb_strtolower((string) $request->input('login')).'|'.$request->ip();

            return [Limit::perMinute(5)->by($key), Limit::perMinute(30)->by($request->ip())];
        });
        // Exam autosave: generous per-attempt limit, protects against runaway clients.
        RateLimiter::for('exam', fn (Request $request) => Limit::perMinute(240)->by('exam|'.($request->user()?->id ?? $request->ip())));

        // Date/time output in the configured display time zone. Storage is UTC.
        Blade::directive('dt', fn ($e) => "<?php echo e(\\App\\Support\\Format::dateTime($e)); ?>");
        // Rich question content is sanitised when saved; it is cleaned again on output as a second line of defence.
        Blade::directive('rich', fn ($e) => "<?php echo \App\Support\RichText::clean({$e}); ?>");
        Blade::directive('date', fn ($e) => "<?php echo e(\\App\\Support\\Format::date($e)); ?>");

        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) {
                $e->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
                app(AuditLogger::class)->log('auth.login', $e->user, [], ['guard' => $e->guard], 'Signed in', $e->user->id);
            }
        });
        Event::listen(Logout::class, function (Logout $e) {
            if ($e->user instanceof User) {
                app(AuditLogger::class)->log('auth.logout', $e->user, [], [], 'Signed out', $e->user->id);
            }
        });
        Event::listen(Failed::class, function (Failed $e) {
            app(AuditLogger::class)->log('auth.failed', $e->user instanceof User ? $e->user : null, [],
                ['login' => (string) ($e->credentials['login'] ?? $e->credentials['username'] ?? '')], 'Failed sign-in attempt',
                $e->user?->getAuthIdentifier());
        });
    }
}
