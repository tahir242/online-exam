@php use App\Support\Format; @endphp
<x-layouts.app title="Registrations">
    <x-page-header title="Registrations" subtitle="Candidates for current and upcoming examinations. Open an examination to register, approve and seat candidates.">
        <x-slot:actions>
            <a href="{{ route('admin.registrations.import') }}" class="btn-secondary"><x-icon name="upload" class="size-4" /> Import from Excel</a>
        </x-slot:actions>
    </x-page-header>
    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Examination</th><th>Date</th><th>Venue</th><th class="text-right">Registered</th><th class="text-right">Awaiting approval</th><th class="text-right">Without seat</th><th></th></tr></thead>
                <tbody>
                @forelse ($exams as $e)
                    <tr>
                        <td><a href="{{ route('admin.registrations.index', $e) }}" class="font-medium text-ink hover:text-brand">{{ $e->title }}</a><span class="block font-mono text-xs text-slate-500">{{ $e->code }}{{ $e->course ? ' · '.$e->course->code : '' }}</span></td>
                        <td class="text-xs whitespace-nowrap">{{ Format::dateTime($e->starts_at) }}</td>
                        <td class="text-xs">{{ $e->mode === 'online' ? 'Online' : ($e->centers->pluck('code')->join(', ') ?: 'No centre') }}</td>
                        <td class="num text-right">{{ $e->approved_count }}</td>
                        <td class="num text-right">@if ($e->pending_count)<span class="badge-amber">{{ $e->pending_count }}</span>@else 0 @endif</td>
                        <td class="num text-right">{{ $e->mode === 'onsite' ? $e->unseated_count : '—' }}</td>
                        <td class="text-right"><a href="{{ route('admin.registrations.index', $e) }}" class="btn-ghost btn-sm">Candidates <x-icon name="arrow-right" class="size-3.5" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty title="No current or upcoming examinations" icon="calendar">Schedule an examination first; its candidates are managed from here.</x-empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
