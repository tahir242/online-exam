<?php

use App\Http\Middleware\ApplicationMaintenance;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequirePasswordChange;
use App\Support\DatabaseErrors;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'app.maintenance' => ApplicationMaintenance::class,
            'password.change' => RequirePasswordChange::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $r) => route($r->user()?->homeRoute() ?? 'login'));
        $middleware->trustProxies(at: env('TRUSTED_PROXIES', '127.0.0.1'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'attempt/*/state', 'attempt/*/answers', 'attempt/*/events', 'attempt/*/heartbeat', 'attempt/*/submit') || $request->expectsJson(),
        );
        $exceptions->dontReportDuplicates();

        // A database outage is shown as a calm 503 page (or JSON for the exam client) rather than a stack trace.
        // With APP_DEBUG=true developers still see the full error.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (config('app.debug') || ! DatabaseErrors::isConnectionFailure($e)) {
                return null;
            }
            $headers = ['Retry-After' => '30'];

            return $request->expectsJson() || $request->is('attempt/*/state', 'attempt/*/answers', 'attempt/*/events', 'attempt/*/heartbeat', 'attempt/*/submit')
                ? response()->json(['message' => 'The service is temporarily unavailable. Your answers will be retried automatically.', 'retry' => true], 503, $headers)
                : response()->view('errors.database', [], 503, $headers);
        });
    })->create();
