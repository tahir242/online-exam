<x-layouts.app :title="'Settings – '.$groups[$group]">
    <h1 class="page-title mb-4">Settings</h1>
    <nav class="mb-6 flex flex-wrap gap-1 border-b border-line text-sm font-medium" aria-label="Settings sections">
        @foreach ($groups as $key => $label)
            <a href="{{ route('admin.settings.edit', $key) }}" @class(['-mb-px border-b-2 px-3 py-2', 'border-brand text-brand-dark' => $key === $group, 'border-transparent text-slate-600 hover:text-ink' => $key !== $group])>{{ $label }}</a>
        @endforeach
    </nav>
    @include('admin.settings.'.$group)
</x-layouts.app>
