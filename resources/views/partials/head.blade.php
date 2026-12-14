@php($brand = app(\App\Services\SettingsService::class)->group('branding'))
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ $brand['color_primary'] }}">
<title>{{ isset($title) && $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
@if ($brand['favicon_path'])
    <link rel="icon" href="{{ route('branding.asset', 'favicon') }}">
@else
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon-32x32.png') }}" type="image/png" sizes="32x32">
    <link rel="icon" href="{{ asset('favicon-16x16.png') }}" type="image/png" sizes="16x16">
@endif
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}" sizes="180x180">
<link rel="manifest" href="{{ route('manifest') }}">
<style>
    :root {
        --brand: {{ $brand['color_primary'] }};
        --brand-dark: {{ $brand['color_primary_dark'] }};
        --brand-tint: {{ $brand['color_accent'] }};
        --brand-secondary: {{ $brand['color_secondary'] }};
        --brand-sidebar: {{ $brand['color_sidebar'] }};
        --brand-header: {{ $brand['color_header'] }};
    }
</style>
@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
@if (trim((string) $brand['custom_css']) !== '')
    {{-- Custom CSS is sanitised on save (no HTML, imports or expressions). --}}
    <style>{!! \App\Support\CssSanitizer::clean($brand['custom_css']) !!}</style>
@endif
