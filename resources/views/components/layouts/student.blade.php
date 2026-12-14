@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="h-full bg-slate-50">
<header class="no-print border-b border-line bg-header">
    <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4 sm:px-6">
        <a href="{{ route('student.dashboard') }}" class="flex items-center gap-3">
            <x-logo class="h-8" />
            <span class="hidden font-display text-sm font-semibold text-ink sm:block">{{ config('app.name') }}</span>
        </a>
        <nav class="ml-4 flex flex-1 gap-1 text-sm font-medium" aria-label="Main">
            <a href="{{ route('student.dashboard') }}" @class(['rounded-lg px-3 py-2', 'bg-brand-tint text-brand-dark' => request()->routeIs('student.dashboard'), 'text-slate-600 hover:bg-slate-100' => ! request()->routeIs('student.dashboard')])>Home</a>
            <a href="{{ route('student.exams') }}" @class(['rounded-lg px-3 py-2', 'bg-brand-tint text-brand-dark' => request()->routeIs('student.exams', 'student.exam.*'), 'text-slate-600 hover:bg-slate-100' => ! request()->routeIs('student.exams', 'student.exam.*')])>My exams</a>
            <a href="{{ route('student.results') }}" @class(['rounded-lg px-3 py-2', 'bg-brand-tint text-brand-dark' => request()->routeIs('student.results*'), 'text-slate-600 hover:bg-slate-100' => ! request()->routeIs('student.results*')])>Results</a>
        </nav>
        @include('partials.user-menu')
    </div>
</header>
<main id="main" class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
    @include('partials.flash')
    {{ $slot }}
</main>
@livewireScripts
@stack('scripts')
</body>
</html>
