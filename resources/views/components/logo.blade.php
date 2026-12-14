@props(['variant' => 'app', 'class' => 'h-9'])
@php($brand = app(\App\Services\SettingsService::class)->group('branding'))
@php($path = $variant === 'login' ? ($brand['login_logo_path'] ?: $brand['logo_path']) : $brand['logo_path'])
@if ($path)
    <img src="{{ route('branding.asset', $variant === 'login' && $brand['login_logo_path'] ? 'login_logo' : 'logo') }}" alt="{{ config('app.name') }}" class="{{ $class }} w-auto">
@else
    {{-- Default mark: an examination sheet with a check, drawn in the brand colour. --}}
    <span {{ $attributes->merge(['class' => 'inline-grid size-9 shrink-0 place-items-center rounded-xl bg-brand text-white shadow-sm']) }} aria-hidden="true">
        <svg viewBox="0 0 32 32" class="size-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 4.5h10l5 5V26a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 8 26V6A1.5 1.5 0 0 1 9 4.5Z" />
            <path d="M12 12.5h6M12 16.5h4" opacity=".7" />
            <path d="m12.5 21.5 2.5 2.5 5-5.5" />
        </svg>
    </span>
@endif
