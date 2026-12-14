<x-layouts.app title="Roles and permissions">
    <x-page-header title="Roles and permissions" subtitle="What each role may do. A user's role is set on their account." />

    <div class="space-y-6" x-data="{ role: @js($roles->keys()->first(fn ($r) => $r !== 'super-admin') ?? 'admin') }">
        <div class="flex flex-wrap gap-2" role="tablist">
            @foreach ($roles as $r)
                <button type="button" role="tab" @click="role = @js($r->name)" :aria-selected="role === @js($r->name)"
                        class="flex items-center gap-2 rounded-xl border px-4 py-2 text-sm font-medium transition"
                        :class="role === @js($r->name) ? 'border-brand bg-brand text-white shadow-sm' : 'border-line bg-white text-slate-600 hover:border-slate-300'">
                    {{ $r->label }} <span class="num rounded-full px-1.5 text-xs" :class="role === @js($r->name) ? 'bg-white/20' : 'bg-slate-100'">{{ $r->users }}</span>
                </button>
            @endforeach
        </div>

        @foreach ($roles as $r)
            <form method="POST" action="{{ route('admin.roles.update', $r->id) }}" x-show="role === @js($r->name)" x-cloak class="card">
                @csrf @method('PUT')
                <div class="card-header">
                    <div>
                        <h2 class="card-title">{{ $r->label }}</h2>
                        <p class="text-xs text-slate-500"><a class="link" href="{{ route('admin.users.index', ['role' => $r->name]) }}">{{ $r->users }} user(s)</a> with this role</p>
                    </div>
                    @if (! in_array($r->name, ['super-admin', 'student'], true))
                        <button class="btn-primary"><x-icon name="check" class="size-4" /> Save permissions</button>
                    @endif
                </div>
                @if ($r->name === 'super-admin')
                    <p class="card-body text-sm text-slate-600">The super administrator always has every permission. This cannot be changed.</p>
                @elseif ($r->name === 'student')
                    <p class="card-body text-sm text-slate-600">Students sign in to take their examinations and see their published results. They have no staff permissions.</p>
                @else
                    <div class="card-body grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($grouped as $group => $perms)
                            <fieldset>
                                <legend class="eyebrow mb-2">{{ $group }}</legend>
                                <div class="space-y-1.5">
                                    @foreach ($perms as $name => $label)
                                        <label class="flex items-start gap-2 text-sm text-slate-700">
                                            <input type="checkbox" name="permissions[]" value="{{ $name }}" class="checkbox mt-0.5" @checked(in_array($name, $r->permissions, true))>
                                            <span>{{ $label }} <code class="text-[11px] text-slate-400">{{ $name }}</code></span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                @endif
            </form>
        @endforeach
    </div>
</x-layouts.app>
