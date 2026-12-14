@props(['title' => null, 'wide' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-full overflow-x-hidden">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-lg focus:bg-white focus:px-3 focus:py-2 focus:shadow-raised">Skip to content</a>

<div x-data="{ nav: false }" @keydown.escape.window="nav = false">
    {{-- Mobile backdrop --}}
    <div x-show="nav" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-[2px] lg:hidden" @click="nav = false"></div>

    {{-- Sidebar: fixed to the viewport; scrolls on its own and never moves with the page content. --}}
    <aside id="sidebar" :class="nav ? 'translate-x-0' : '-translate-x-full'"
           class="no-print fixed inset-y-0 left-0 z-50 flex h-dvh w-72 -translate-x-full flex-col bg-sidebar shadow-overlay transition-transform duration-300 ease-out lg:translate-x-0 lg:shadow-none"
           aria-label="Sidebar">
        <div class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-5">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3">
                <x-logo class="h-9" />
                <span class="truncate font-display text-[0.95rem] leading-tight font-semibold text-white">{{ config('app.name') }}</span>
            </a>
            <button type="button" class="btn-icon ml-auto text-white/60 hover:bg-white/10 hover:text-white lg:hidden" @click="nav = false" aria-label="Close menu"><x-icon name="x" class="size-5" /></button>
        </div>
        <nav class="flex-1 overflow-y-auto overscroll-contain px-3 py-4 [scrollbar-color:rgb(255_255_255/0.15)_transparent] [scrollbar-width:thin]" aria-label="Main">
            @include('partials.staff-nav')
        </nav>
        <div class="flex shrink-0 items-center gap-3 border-t border-white/10 px-4 py-3">
            <span class="grid size-8 place-items-center rounded-full bg-white/10 text-xs font-semibold text-white">{{ auth()->user()->initials() }}</span>
            <div class="min-w-0 text-xs">
                <p class="truncate font-medium text-white/90">{{ auth()->user()->name }}</p>
                <p class="truncate text-white/45">{{ auth()->user()->username }}</p>
            </div>
        </div>
    </aside>

    {{-- Page --}}
    <div class="flex min-h-dvh min-w-0 flex-col lg:pl-72 print:pl-0">
        <header class="no-print sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b border-line bg-header/90 px-4 backdrop-blur supports-[backdrop-filter]:bg-header/75 sm:px-6 lg:px-8">
            <button type="button" class="btn-icon -ml-2 lg:hidden" @click="nav = true" aria-label="Open menu" aria-controls="sidebar" :aria-expanded="nav"><x-icon name="menu" class="size-6" /></button>
            <div class="min-w-0 flex-1 truncate font-display text-sm font-semibold text-slate-700">{{ $title }}</div>
            @include('partials.user-menu')
        </header>
        <main id="main" @class(['mx-auto w-full flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8 animate-enter', 'max-w-7xl' => ! $wide, 'max-w-[110rem]' => $wide])>
            @include('partials.flash')
            {{ $slot }}
        </main>
        <footer class="no-print border-t border-line px-4 py-4 text-center text-xs text-slate-400 sm:px-6 lg:px-8">
            {{ config('app.name') }} · {{ app(\App\Services\SettingsService::class)->get('general.app_description') }}
        </footer>
    </div>
</div>
<x-toast />
@livewireScripts
@stack('scripts')
</body>
</html>
