<form method="POST" action="{{ route('admin.settings.update', 'general') }}" class="card max-w-4xl">
    @csrf @method('PUT')
    <div class="card-body grid gap-5 sm:grid-cols-2">
        <x-input name="app_name" label="System name" :value="$v['app_name']" :required="true" maxlength="100" />
        <x-input name="app_url" type="url" label="System URL" :value="$v['app_url']" :required="true" help="Used in e-mails and as the base of the SSO redirect URI." />
        <x-input name="organization" label="Organisation" :value="$v['organization']" help="Shown on printed results and in e-mails." class="sm:col-span-2" />
        <x-input name="app_description" label="Description" :value="$v['app_description']" class="sm:col-span-2" />
        <x-select name="timezone" label="Display time zone" :options="array_combine($timezones, $timezones)" :value="$v['timezone']" :required="true" help="All times are stored in UTC and shown in this zone." />
        <x-select name="date_format" label="Date format" :options="$dateFormats" :value="$v['date_format']" :required="true" />
        <x-select name="time_format" label="Time format" :options="['h:i A' => '12-hour (02:30 PM)', 'H:i' => '24-hour (14:30)']" :value="$v['time_format']" :required="true" />
        <x-input name="pagination" type="number" min="10" max="200" label="Rows per page" :value="$v['pagination']" :required="true" />
        <x-input name="session_timeout" type="number" min="15" max="1440" label="Session timeout (minutes of inactivity)" :value="$v['session_timeout']" :required="true" help="Should be longer than the longest examination." />
    </div>
    <div class="card-body grid gap-4 border-t border-line">
        <x-checkbox name="maintenance_mode" label="Maintenance mode – only administrators can use the system" :checked="$v['maintenance_mode']" />
        <x-textarea name="maintenance_message" label="Maintenance message" :value="$v['maintenance_message']" rows="2" />
    </div>
    <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Save</button></div>
</form>
