<x-layouts.guest title="Forgot password">
    <h2 class="font-display text-2xl font-semibold text-ink">Reset your password</h2>
    @if ($mailEnabled)
        <p class="mt-1 text-sm text-slate-500">Enter the e-mail address registered on your account and we will send you a reset link.</p>
        <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
            @csrf
            <x-input name="email" type="email" label="E-mail address" autocomplete="email" required autofocus />
            <button type="submit" class="btn-primary w-full py-2.5">Send reset link</button>
        </form>
    @else
        <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            E-mail is not configured for this system. Please ask the examination office to reset your password.
        </p>
    @endif
    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-brand hover:underline">Back to sign in</a></p>
</x-layouts.guest>
