{{-- Identity photo with an initials fallback. Sizes: xs, sm, md, lg, xl. --}}
@props(['user', 'size' => 'md'])
@php
    $classes = ['xs' => 'size-6 text-[10px]', 'sm' => 'size-8 text-xs', 'md' => 'size-10 text-sm', 'lg' => 'size-16 text-lg', 'xl' => 'size-28 text-3xl'][$size] ?? 'size-10 text-sm';
    $initials = collect(preg_split('/\s+/', trim((string) $user?->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('');
@endphp
@if ($user?->avatar_path)
    <img src="{{ route('users.photo', ['user' => $user->id, 'v' => substr(md5($user->avatar_path), 0, 8)]) }}" alt="Photo of {{ $user->name }}" loading="lazy" decoding="async"
         {{ $attributes->merge(['class' => "$classes shrink-0 rounded-full object-cover ring-1 ring-line bg-slate-100"]) }}>
@else
    <span aria-hidden="true" {{ $attributes->merge(['class' => "$classes grid shrink-0 place-items-center rounded-full bg-brand-tint font-semibold text-brand-dark"]) }}>{{ $initials ?: '?' }}</span>
@endif
