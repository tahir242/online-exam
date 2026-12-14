<!DOCTYPE html>
<html lang="en"><head>@include('partials.head', ['title' => 'Maintenance'])</head>
<body class="grid min-h-screen place-items-center bg-slate-50 px-4">
<div class="card card-body max-w-md text-center">
    <x-icon name="cog" class="mx-auto size-10 text-brand" />
    <h1 class="mt-3 font-display text-xl font-semibold">Scheduled maintenance</h1>
    <p class="mt-2 text-slate-600">{{ $message }}</p>
    <form method="POST" action="{{ route('logout') }}" class="mt-6">@csrf<button class="btn-secondary">Sign out</button></form>
</div>
</body></html>
