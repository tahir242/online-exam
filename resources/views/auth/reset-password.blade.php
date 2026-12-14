<x-layouts.guest title="Choose a new password">
    <h2 class="font-display text-2xl font-semibold text-ink">Choose a new password</h2>
    <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-input name="email" type="email" label="E-mail address" :value="$email" required />
        <x-input name="password" type="password" label="New password" help="At least 8 characters including letters and numbers." autocomplete="new-password" required />
        <x-input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />
        <button type="submit" class="btn-primary w-full py-2.5">Reset password</button>
    </form>
</x-layouts.guest>
