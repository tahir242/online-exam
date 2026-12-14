<x-layouts.guest title="Sign in">
    <h2 class="font-display text-2xl font-semibold text-ink">Sign in</h2>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5" x-data="{ busy: false, show: false }" @submit="busy = true">
        @csrf
        <x-input name="login" label="Username or e-mail" autocomplete="username" autofocus required />
        <div>
            <label for="password" class="label">Password</label>
            <div class="relative">
                <input :type="show ? 'text' : 'password'" name="password" id="password" required autocomplete="current-password" class="input pr-16">
                <button type="button" class="absolute inset-y-0 right-0 px-3 text-xs font-semibold text-slate-500 hover:text-ink" @click="show = !show" x-text="show ? 'Hide' : 'Show'"></button>
            </div>
        </div>
        <div class="flex items-center justify-between">
            <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" value="1" class="checkbox"> Keep me signed in
            </label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-brand hover:underline">Forgot password?</a>
        </div>
        <button type="submit" class="btn-primary w-full py-2.5" :disabled="busy">
            <span x-show="!busy">Sign in</span><span x-show="busy" x-cloak>Signing in…</span>
        </button>
    </form>

    @if ($oidc['enabled'] && $oidc['show_button'] && $oidc['client_id'])
        <div class="my-6 flex items-center gap-3 text-xs text-slate-400"><span class="h-px flex-1 bg-line"></span>or<span class="h-px flex-1 bg-line"></span></div>
        <a href="{{ route('auth.oidc.redirect') }}" class="btn-secondary w-full py-2.5"><x-icon name="key" class="size-4" /> {{ $oidc['button_label'] ?: 'Sign in with '.$oidc['display_name'] }}</a>
    @endif
</x-layouts.guest>
