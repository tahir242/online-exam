<nav class="mb-6 flex gap-1 overflow-x-auto border-b border-line" aria-label="Examination venues">
    @foreach ([['admin.centers.index', 'admin.centers.*', 'Centres', 'building'], ['admin.rooms.index', 'admin.rooms.*', 'Rooms', 'squares'], ['admin.invigilators.index', 'admin.invigilators.*', 'Invigilators', 'user-group']] as [$route, $pattern, $label, $icon])
        @php($active = request()->routeIs($pattern))
        <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
           class="-mb-px flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition {{ $active ? 'border-brand text-brand' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-ink' }}">
            <x-icon :name="$icon" class="size-4" /> {{ $label }}
        </a>
    @endforeach
</nav>
