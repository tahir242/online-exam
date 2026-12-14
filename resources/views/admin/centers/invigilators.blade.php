<x-layouts.app title="Invigilators">
    <x-page-header title="Examination venues" subtitle="Staff who invigilate, the centres they work at and their upcoming duties." />
    @include('admin.centers.tabs')
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
        <x-input name="q" label="Search" :value="request('q')" placeholder="Name or username" class="min-w-56" />
        <button class="btn-secondary"><x-icon name="search" class="size-4" /> Search</button>
    </form>
    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Name</th><th>Centres</th><th class="text-right">Upcoming duties</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($staff as $u)
                    <tr>
                        <td><a href="{{ route('admin.users.show', $u) }}" class="font-medium text-ink hover:text-brand">{{ $u->name }}</a><span class="block text-xs text-slate-500">{{ $u->username }}</span></td>
                        <td class="text-sm">@forelse ($u->centers as $c)<a href="{{ route('admin.centers.show', $c) }}" class="badge-gray mr-1">{{ $c->code }}</a>@empty<span class="text-slate-400">—</span>@endforelse</td>
                        <td class="num text-right">{{ $u->upcoming_duties_count }}</td>
                        <td><span class="{{ $u->is_active ? 'badge-green' : 'badge-slate' }}">{{ $u->is_active ? 'Active' : 'Inactive' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4"><x-empty title="No invigilators" icon="user-group">Give staff the Invigilator role, or assign them to a centre from the centre's page.</x-empty></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $staff->links() }}</div>
    <p class="mt-3 text-xs text-slate-500">Duties for a particular examination are assigned on that examination's page. {{ $upcomingExams }} examination(s) are upcoming or running.</p>
</x-layouts.app>
