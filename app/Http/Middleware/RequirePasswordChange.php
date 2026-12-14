<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Users given a temporary password must choose their own before using the system. */
class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->must_change_password && ! $request->routeIs('profile.edit', 'profile.password', 'logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'You must change your password first.'], 403);
            }

            return redirect()->route('profile.edit')->with('warning', 'Please choose a new password before continuing.');
        }

        return $next($request);
    }
}
