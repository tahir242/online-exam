<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.settings.update', 'mail') }}" class="card lg:col-span-2">
        @csrf @method('PUT')
        <div class="card-header"><h2 class="font-display font-semibold">SMTP (PHPMailer)</h2></div>
        <div class="card-body grid gap-5 sm:grid-cols-2">
            <x-checkbox name="enabled" label="Send e-mail" :checked="$v['enabled']" class="sm:col-span-2" help="When off, password-reset and notification e-mails are not sent." />
            <x-input name="host" label="SMTP host" :value="$v['host']" />
            <x-input name="port" type="number" label="Port" :value="$v['port']" :required="true" />
            <x-select name="encryption" label="Encryption" :options="['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None']" :value="$v['encryption']" :required="true" />
            <x-input name="timeout" type="number" label="Timeout (seconds)" :value="$v['timeout']" :required="true" />
            <x-input name="username" label="Username" :value="$v['username']" autocomplete="off" />
            @include('admin.settings.secret', ['name' => 'password', 'label' => 'Password', 'isSet' => $secrets['password'] ?? false, 'clear' => 'clear_password'])
            <x-input name="from_email" type="email" label="From address" :value="$v['from_email']" />
            <x-input name="from_name" label="From name" :value="$v['from_name']" />
            <x-input name="reply_to" type="email" label="Reply-to (optional)" :value="$v['reply_to']" />
        </div>
        <div class="card-header border-t"><h2 class="font-display font-semibold">Templates</h2><span class="text-xs text-slate-500">Placeholders: {name} {username} {url} {link} {expires} {exam}</span></div>
        <div class="card-body space-y-5">
            @foreach (['password_reset' => 'Password reset', 'account_created' => 'Account created', 'result_published' => 'Result published'] as $tpl => $label)
                <div class="space-y-2">
                    <p class="font-medium">{{ $label }}</p>
                    <x-input :name="'tpl_'.$tpl.'_subject'" label="Subject" :value="$v['tpl_'.$tpl.'_subject']" :required="true" />
                    <x-textarea :name="'tpl_'.$tpl.'_body'" label="Body" :value="$v['tpl_'.$tpl.'_body']" rows="5" :required="true" />
                </div>
            @endforeach
        </div>
        <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-primary">Save</button></div>
    </form>
    <form method="POST" action="{{ route('admin.settings.mail.test') }}" class="card h-fit">
        @csrf
        <div class="card-header"><h2 class="font-display font-semibold">Send a test e-mail</h2></div>
        <div class="card-body space-y-3">
            <p class="help">Uses the saved settings. Save first if you changed them.</p>
            <x-input name="to" type="email" label="Recipient" :value="auth()->user()->email" :required="true" />
        </div>
        <div class="flex justify-end border-t border-line px-5 py-4"><button class="btn-secondary"><x-icon name="mail" class="size-4" /> Send test</button></div>
    </form>
</div>
