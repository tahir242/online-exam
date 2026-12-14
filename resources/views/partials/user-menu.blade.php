<div x-data="{ open: false }" class="relative" @keydown.escape="open = false">
    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-full p-1 pr-3 text-sm hover:bg-slate-100" :aria-expanded="open">
        <x-avatar :user="auth()->user()" size="sm" />
        <span class="hidden font-medium text-slate-700 sm:block">{{ auth()->user()->name }}</span>
    </button>
    <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity
         class="absolute right-0 z-50 mt-2 w-56 rounded-xl border border-line bg-white py-1 shadow-lg">
        <div class="border-b border-line px-4 py-2 text-xs text-slate-500">
            {{ auth()->user()->getRoleNames()->map(fn ($r) => \App\Support\Permissions::roleLabels()[$r] ?? $r)->implode(', ') }}
        </div>
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50"><x-icon name="user" class="size-4" /> My profile</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50"><x-icon name="logout" class="size-4" /> Sign out</button>
        </form>
    </div>
</div>
