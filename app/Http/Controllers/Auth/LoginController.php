<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\LocalAuthenticator;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(SettingsService $settings): View
    {
        return view('auth.login', ['oidc' => $settings->group('oidc')]);
    }

    public function store(LoginRequest $request, LocalAuthenticator $auth): RedirectResponse
    {
        $login = (string) $request->input('login');
        $key = 'login:'.Str::lower($login).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'login' => "Too many sign-in attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $user = $auth->findUser($login);

        if (! $user || ! $auth->verify($user, (string) $request->input('password'))) {
            RateLimiter::hit($key, 60);
            $auth->fail($user, $login);
            throw ValidationException::withMessages(['login' => 'The username or password is incorrect.']);
        }

        if (! $user->is_active) {
            $auth->fail($user, $login);
            throw ValidationException::withMessages(['login' => 'Your account is deactivated. Please contact the examination office.']);
        }

        RateLimiter::clear($key);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route($user->homeRoute()));
    }

    public function destroy(Request $request, SettingsService $settings): RedirectResponse
    {
        $viaOidc = (bool) $request->session()->get('oidc.id_token');
        $idToken = $request->session()->get('oidc.id_token');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $oidc = $settings->group('oidc');
        if ($viaOidc && $oidc['logout_behavior'] === 'provider' && $oidc['end_session_endpoint']) {
            $query = http_build_query(array_filter([
                'id_token_hint' => $idToken,
                'post_logout_redirect_uri' => route('login'),
                'client_id' => $oidc['client_id'],
            ]));

            return redirect()->away($oidc['end_session_endpoint'].'?'.$query);
        }

        return redirect()->route('login')->with('success', 'You have been signed out.');
    }
}
