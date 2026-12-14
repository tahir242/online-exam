<x-layouts.app title="Announcements">
    <h1 class="page-title mb-6">Announcements</h1>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <ul class="divide-y divide-line">
                @forelse ($announcements as $a)
                    @php($live = $a->published_at && $a->published_at->isPast() && (! $a->expires_at || $a->expires_at->isFuture()))
                    <li class="flex gap-4 px-5 py-4">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $a->title }} <span class="{{ $live ? 'badge-green' : 'badge-gray' }} ml-1">{{ $live ? 'Visible' : ($a->published_at && $a->published_at->isFuture() ? 'Scheduled' : ($a->published_at ? 'Expired' : 'Draft')) }}</span>
                                <span class="badge-blue">{{ ['all' => 'Everyone', 'students' => 'Students', 'staff' => 'Staff'][$a->audience] }}</span></p>
                            <p class="mt-1 line-clamp-2 text-sm text-slate-600">{{ $a->body }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $a->published_at ? 'From '.\App\Support\Format::dateTime($a->published_at) : 'Not published' }}{{ $a->expires_at ? ' until '.\App\Support\Format::dateTime($a->expires_at) : '' }}</p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <a href="{{ route('admin.announcements.edit', $a) }}" class="btn-ghost btn-sm">Edit</a>
                            <form method="POST" action="{{ route('admin.announcements.destroy', $a) }}" x-data x-confirm="Delete this announcement?">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-red-700">Delete</button></form>
                        </div>
                    </li>
                @empty
                    <li><x-empty title="No announcements" icon="megaphone" /></li>
                @endforelse
            </ul>
            <div class="p-4">{{ $announcements->links() }}</div>
        </div>
        <form method="POST" action="{{ $editing->exists ? route('admin.announcements.update', $editing) : route('admin.announcements.store') }}" class="card h-fit">
            @csrf @if ($editing->exists) @method('PUT') @endif
            <div class="card-header"><h2 class="font-display font-semibold">{{ $editing->exists ? 'Edit announcement' : 'New announcement' }}</h2></div>
            <div class="card-body space-y-4">
                <x-input name="title" label="Title" :value="$editing->title" :required="true" maxlength="255" />
                <x-textarea name="body" label="Message" :value="$editing->body" rows="5" :required="true" dir="auto" />
                <x-select name="audience" label="Shown to" :options="['all' => 'Everyone', 'students' => 'Students', 'staff' => 'Staff']" :value="$editing->audience" :required="true" />
                <x-input name="published_at" type="datetime-local" label="Publish from" :value="\App\Support\Format::inputDateTime($editing->published_at)" help="Leave empty to keep as a draft." />
                <x-input name="expires_at" type="datetime-local" label="Hide after (optional)" :value="\App\Support\Format::inputDateTime($editing->expires_at)" />
            </div>
            <div class="flex justify-end gap-2 border-t border-line px-5 py-4">
                @if ($editing->exists)<a href="{{ route('admin.announcements.index') }}" class="btn-ghost">Cancel</a>@endif
                <button class="btn-primary">Save</button>
            </div>
        </form>
    </div>
</x-layouts.app>
