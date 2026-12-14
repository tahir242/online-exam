<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Soft maintenance mode controlled from General Settings: administrators keep access so they can
 * switch it off; everyone else sees the maintenance message. (Hard maintenance via `php artisan down`
 * remains available for deployments.)
 */
class ApplicationMaintenance
{
    public function __construct(private SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->get('general.maintenance_mode')) {
            return $next($request);
        }
        $user = $request->user();
        if ($user && $user->hasAnyRole([User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN])) {
            return $next($request);
        }
        if ($request->routeIs('logout')) {
            return $next($request);
        }
        $message = (string) $this->settings->get('general.maintenance_message');

        return $request->expectsJson()
            ? response()->json(['message' => $message], 503)
            : response()->view('errors.maintenance', ['message' => $message], 503);
    }
}
