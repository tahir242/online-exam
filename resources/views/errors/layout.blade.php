{{--
    Shared error page. It must never touch the database, the session or the settings service:
    it is also rendered when those are unavailable.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    @if (is_file(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
</head>
<body class="grid min-h-screen place-items-center bg-slate-50 px-4 font-sans text-ink" style="font-family:system-ui,sans-serif">
<main class="card card-body w-full max-w-md text-center animate-pop" style="max-width:28rem;margin:auto;text-align:center">
    <img src="{{ asset('images/illustrations/'.trim($__env->yieldContent('image', 'error')).'.svg') }}" alt="" width="200" height="150" class="mx-auto h-32 w-auto">
    <p class="mt-4 font-display text-sm font-semibold tracking-wider text-brand uppercase">@yield('code')</p>
    <h1 class="mt-1 font-display text-2xl font-semibold">@yield('title')</h1>
    <p class="mt-3 text-slate-600">@yield('message')</p>
    <div class="mt-6 flex flex-wrap justify-center gap-2">
        @section('actions')
            <a href="{{ url('/') }}" class="btn-primary">Go to the home page</a>
        @show
    </div>
</main>
</body>
</html>
