@props(['title' => null])
@php($brand = app(\App\Services\SettingsService::class)->group('branding'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="h-full">
<div class="grid min-h-full lg:grid-cols-2">
    <div class="relative hidden overflow-hidden bg-sidebar lg:block">
        @if ($brand['login_background_path'])
            <img src="{{ route('branding.asset', 'login_background') }}" alt="" class="absolute inset-0 size-full object-cover opacity-40">
        @endif
        <div class="absolute inset-0 bg-gradient-to-br from-brand-dark/90 via-brand/70 to-sidebar/90"></div>
        <div class="relative flex h-full flex-col justify-between p-12 text-white">
            <x-logo variant="login" class="h-14" />
            <div>
                <h1 class="font-display text-4xl leading-tight font-semibold">{{ config('app.name') }}</h1>
                <p class="mt-3 max-w-md text-lg text-white/80">{{ app(\App\Services\SettingsService::class)->get('general.app_description') }}</p>
            </div>
            <p class="text-sm text-white/60">Accounts are issued by the examination office.</p>
        </div>
    </div>
    <main class="flex items-center justify-center px-4 py-12 sm:px-8">
        <div class="w-full max-w-sm">
            <div class="mb-8 lg:hidden"><x-logo variant="login" class="h-12" /></div>
            @include('partials.flash', ['hideErrorSummary' => true])
            {{ $slot }}
        </div>
    </main>
</div>
@livewireScripts
</body>
</html>
