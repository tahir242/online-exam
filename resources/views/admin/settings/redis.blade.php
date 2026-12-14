<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.settings.update', 'redis') }}" class="card lg:col-span-2">
        @csrf @method('PUT')
        <div class="card-body grid gap-5 sm:grid-cols-2">
            <x-input name="host" label="Host" :value="$v['host']" :required="true" />
            <x-input name="port" type="number" label="Port" :value="$v['port']" :required="true" />
            <x-input name="username" label="Username (ACL, optional)" :value="$v['username']" autocomplete="off" />
            @include('admin.settings.secret', ['name' => 'password', 'label' => 'Password', 'isSet' => $secrets['password'] ?? false, 'clear' => 'clear_password'])
            <x-input name="database" type="number" min="0" max="15" label="Database (queue / session)" :value="$v['database']" :required="true" />
            <x-input name="cache_database" type="number" min="0" max="15" label="Cache database" :value="$v['cache_database']" :required="true" />
            <x-input name="timeout" type="number" step="0.5" label="Connect timeout (seconds)" :value="$v['timeout']" :required="true" />
        </div>
        <div class="card-body space-y-3 border-t border-line">
            <x-checkbox name="use_for_cache" label="Use Redis for cache" :checked="$v['use_for_cache']" />
            <x-checkbox name="use_for_queue" label="Use Redis for queues" :checked="$v['use_for_queue']" help="Restart the queue workers after changing this." />
            <x-checkbox name="use_for_session" label="Use Redis for sessions" :checked="$v['use_for_session']" help="Switching signs everybody out once. Do not switch during an examination." />
            <p class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600">If Redis becomes unreachable the system falls back to database drivers automatically (checked every 30 seconds). Examination answers are always stored in the database, never only in Redis.</p>
        </div>
        <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Save</button></div>
    </form>
    <div class="space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Currently active drivers</h2></div>
            <dl class="divide-y divide-line text-sm">
                @foreach ($redisActive as $k => $d)<div class="flex justify-between px-5 py-2"><dt class="text-slate-500">{{ ucfirst($k) }}</dt><dd class="font-mono">{{ $d }}</dd></div>@endforeach
            </dl>
        </div>
        <form method="POST" action="{{ route('admin.settings.redis.test') }}" class="card card-body">
            @csrf
            <p class="help mb-3">Tests the saved connection settings.</p>
            <button class="btn-secondary w-full"><x-icon name="signal" class="size-4" /> Test connection</button>
        </form>
    </div>
</div>
