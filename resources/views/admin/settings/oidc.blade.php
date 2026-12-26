<div class="grid gap-6 lg:grid-cols-3">
    <form method="POST" action="{{ route('admin.settings.update', 'oidc') }}" class="space-y-6 lg:col-span-2">
        @csrf @method('PUT')
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Provider</h2></div>
            <div class="card-body grid gap-5 sm:grid-cols-2">
                <x-checkbox name="enabled" label="Enable single sign-on" :checked="$v['enabled']" class="sm:col-span-2" />
                <x-input name="display_name" label="Provider display name" :value="$v['display_name']" :required="true" />
                <x-input name="button_label" label="Login button text" :value="$v['button_label']" :required="true" />
                <x-checkbox name="show_button" label="Show the button on the login page" :checked="$v['show_button']" class="sm:col-span-2" />
                <x-input name="issuer" type="url" label="Issuer URL" :value="$v['issuer']" class="sm:col-span-2" help="Must exactly match the 'iss' claim in tokens." />
                <x-input name="discovery_url" type="url" label="Discovery URL (optional)" :value="$v['discovery_url']" class="sm:col-span-2" help="Defaults to {issuer}/.well-known/openid-configuration. Endpoints below override discovery." />
                <x-input name="authorization_endpoint" type="url" label="Authorization endpoint" :value="$v['authorization_endpoint']" />
                <x-input name="token_endpoint" type="url" label="Token endpoint" :value="$v['token_endpoint']" />
                <x-input name="userinfo_endpoint" type="url" label="UserInfo endpoint" :value="$v['userinfo_endpoint']" />
                <x-input name="jwks_uri" type="url" label="JWKS URI" :value="$v['jwks_uri']" />
                <x-input name="end_session_endpoint" type="url" label="End-session (logout) endpoint" :value="$v['end_session_endpoint']" class="sm:col-span-2" />
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Client</h2></div>
            <div class="card-body grid gap-5 sm:grid-cols-2">
                <x-input name="client_id" label="Client ID" :value="$v['client_id']" autocomplete="off" />
                @include('admin.settings.secret', ['name' => 'client_secret', 'label' => 'Client secret', 'isSet' => $secrets['client_secret'] ?? false, 'clear' => 'clear_client_secret'])
                <x-input name="redirect_uri" type="url" label="Redirect URI" :value="$v['redirect_uri']" :required="true" class="sm:col-span-2" help="Register exactly this URL with the provider." />
                <x-input name="scopes" label="Scopes" :value="$v['scopes']" :required="true" />
                <x-select name="token_auth_method" label="Token endpoint authentication" :options="['client_secret_post' => 'client_secret_post', 'client_secret_basic' => 'client_secret_basic', 'none' => 'none (public client + PKCE)']" :value="$v['token_auth_method']" :required="true" />
                <x-checkbox name="pkce_enabled" label="Use PKCE" :checked="$v['pkce_enabled']" />
                <x-select name="pkce_method" label="PKCE method" :options="['S256' => 'S256', 'plain' => 'plain']" :value="$v['pkce_method']" :required="true" />
                <x-checkbox name="verify_ssl" label="Verify the provider's TLS certificate" :checked="$v['verify_ssl']" help="Only turn off for testing with self-signed certificates." />
                <x-input name="clock_skew" type="number" min="0" max="600" label="Allowed clock skew (seconds)" :value="$v['clock_skew']" :required="true" />
                <x-input name="extra_auth_params" label="Extra authorization parameters" :value="$v['extra_auth_params']" class="sm:col-span-2" placeholder="prompt=login" />
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h2 class="font-display font-semibold">Claims and accounts</h2></div>
            <div class="card-body grid gap-5 sm:grid-cols-2">
                <x-input name="claim_identifier" label="Identifier claim" :value="$v['claim_identifier']" :required="true" />
                <x-input name="claim_email" label="E-mail claim" :value="$v['claim_email']" :required="true" />
                <x-input name="claim_name" label="Name claim" :value="$v['claim_name']" :required="true" />
                <x-input name="claim_username" label="Username claim" :value="$v['claim_username']" :required="true" />
                <x-checkbox name="auto_link" label="Link to an existing account with the same e-mail" :checked="$v['auto_link']" class="sm:col-span-2" />
                <x-checkbox name="auto_link_username" label="Also link by username when no e-mail matches" :checked="$v['auto_link_username']" class="sm:col-span-2" help="Only turn this on when the provider's administrators assign usernames and they mean the same person here. If people can choose their username, they could take over any account, including an administrator's." />
                <x-checkbox name="auto_create" label="Create accounts automatically for unknown users" :checked="$v['auto_create']" class="sm:col-span-2" help="Off by default. When off, only users who already have an account can sign in." />
                <x-select name="default_role" label="Role for automatically created accounts" :options="array_intersect_key($roleLabels, array_flip(['student', 'invigilator', 'examiner']))" :value="$v['default_role']" :required="true" />
                <x-select name="logout_behavior" label="Sign-out" :options="['local' => 'Sign out of this system only', 'provider' => 'Also sign out at the provider']" :value="$v['logout_behavior']" :required="true" />
            </div>
        </div>
        <div class="flex justify-end"><button class="btn-primary">Save single sign-on settings</button></div>
    </form>
    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.settings.oidc.test') }}" class="card card-body">
            @csrf
            <p class="help mb-3">Checks discovery, endpoints and signing keys using the saved settings. Nobody is signed in.</p>
            <button class="btn-secondary w-full"><x-icon name="signal" class="size-4" /> Test configuration</button>
        </form>
        @if (session('oidc_checks'))
            <div class="card">
                <div class="card-header"><h2 class="font-display font-semibold">Test results</h2></div>
                <ul class="divide-y divide-line text-sm">
                    @foreach (session('oidc_checks') as [$label, $ok, $detail])
                        <li class="px-5 py-2.5"><span class="{{ $ok ? 'text-emerald-700' : 'text-red-700' }}">{{ $ok ? '✓' : '✗' }}</span> <span class="font-medium">{{ $label }}</span><span class="block text-xs break-all text-slate-500">{{ $detail }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="card card-body text-sm text-slate-600 space-y-2">
            <p class="font-semibold text-ink">Security</p>
            <p>ID tokens are validated for signature (JWKS), issuer, audience, expiry and nonce; the state parameter and PKCE protect the callback. The client secret is stored encrypted and is never shown again.</p>
        </div>
    </div>
</div>
