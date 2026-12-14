<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Auth\OidcClient;
use App\Services\Auth\OidcException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class OidcController extends Controller
{
    public function redirect(OidcClient $oidc): RedirectResponse
    {
        abort_unless($oidc->enabled(), 404);
        try {
            return redirect()->away($oidc->authorizationUrl());
        } catch (Throwable $e) {
            Log::error('OIDC redirect failed', ['error' => $e->getMessage()]);

            return redirect()->route('login')->withErrors(['login' => 'Single sign-on is currently unavailable. Please use your username and password.']);
        }
    }

    public function callback(Request $request, OidcClient $oidc, AuditLogger $audit): RedirectResponse
    {
        abort_unless($oidc->enabled(), 404);
        try {
            $result = $oidc->handleCallback($request->query());
        } catch (OidcException $e) {
            $audit->log('auth.oidc_failed', null, [], ['reason' => $e->reason], $e->getMessage());

            return redirect()->route('login')->withErrors(['login' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('OIDC callback error', ['error' => $e->getMessage()]);

            return redirect()->route('login')->withErrors(['login' => 'Single sign-on failed. Please try again or use your password.']);
        }

        Auth::login($result['user']);
        $request->session()->regenerate();
        $request->session()->put('oidc.id_token', $result['id_token']);

        return redirect()->intended(route($result['user']->homeRoute()));
    }
}
