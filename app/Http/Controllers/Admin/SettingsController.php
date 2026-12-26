<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiProvider;
use App\Services\Ai\AiManager;
use App\Services\AuditLogger;
use App\Services\Auth\OidcClient;
use App\Services\MailService;
use App\Services\RedisDiagnostics;
use App\Services\SettingsService;
use App\Support\Permissions;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Settings screens. Secrets are write-only: the form never receives them and an empty
 * field keeps the stored (encrypted) value. Every change is audited without secret values.
 */
class SettingsController extends Controller
{
    public const GROUPS = [
        'general' => 'General',
        'branding' => 'Branding',
        'mail' => 'E-mail',
        'oidc' => 'Single sign-on (OIDC)',
        'redis' => 'Redis',
        'exam' => 'Examination defaults',
        'ai' => 'AI',
    ];

    public const ASSETS = ['logo_path' => 'logo', 'login_logo_path' => 'login_logo', 'favicon_path' => 'favicon', 'login_background_path' => 'login_background'];

    public function __construct(private SettingsService $settings, private AuditLogger $audit) {}

    private function rules(string $group): array
    {
        $color = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        return match ($group) {
            'general' => [
                'app_name' => ['required', 'string', 'max:100'],
                'app_description' => ['nullable', 'string', 'max:255'],
                'organization' => ['nullable', 'string', 'max:150'],
                'app_url' => ['required', 'url', 'max:255'],
                'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
                'date_format' => ['required', Rule::in(array_keys(self::dateFormats()))],
                'time_format' => ['required', Rule::in(['h:i A', 'H:i'])],
                'pagination' => ['required', 'integer', 'min:10', 'max:200'],
                'session_timeout' => ['required', 'integer', 'min:15', 'max:1440'],
                'maintenance_mode' => ['boolean'],
                'maintenance_message' => ['nullable', 'string', 'max:500'],
            ],
            'branding' => [
                'color_primary' => $color, 'color_primary_dark' => $color, 'color_secondary' => $color,
                'color_accent' => $color, 'color_sidebar' => $color, 'color_header' => $color,
                'email_app_name' => ['required', 'string', 'max:100'],
                'custom_css' => ['nullable', 'string', 'max:20000'],
                'logo' => ['nullable', 'file', 'max:1024', 'mimes:png,jpg,jpeg,svg,webp'],
                'login_logo' => ['nullable', 'file', 'max:1024', 'mimes:png,jpg,jpeg,svg,webp'],
                'favicon' => ['nullable', 'file', 'max:256', 'mimes:png,ico,svg'],
                'login_background' => ['nullable', 'file', 'max:3072', 'mimes:png,jpg,jpeg,webp'],
                'remove' => ['array'], 'remove.*' => [Rule::in(array_keys(self::ASSETS))],
            ],
            'mail' => [
                'enabled' => ['boolean'],
                'host' => ['nullable', 'required_if:enabled,1', 'string', 'max:255'],
                'port' => ['required', 'integer', 'min:1', 'max:65535'],
                'username' => ['nullable', 'string', 'max:255'],
                'password' => ['nullable', 'string', 'max:255'],
                'encryption' => ['required', 'in:tls,ssl,none'],
                'from_email' => ['nullable', 'required_if:enabled,1', 'email', 'max:255'],
                'from_name' => ['nullable', 'string', 'max:100'],
                'reply_to' => ['nullable', 'email', 'max:255'],
                'timeout' => ['required', 'integer', 'min:3', 'max:120'],
                'tpl_password_reset_subject' => ['required', 'string', 'max:200'], 'tpl_password_reset_body' => ['required', 'string', 'max:5000', 'regex:/\{link\}/'],
                'tpl_account_created_subject' => ['required', 'string', 'max:200'], 'tpl_account_created_body' => ['required', 'string', 'max:5000'],
                'tpl_result_published_subject' => ['required', 'string', 'max:200'], 'tpl_result_published_body' => ['required', 'string', 'max:5000'],
                'clear_password' => ['boolean'],
            ],
            'redis' => [
                'host' => ['required', 'string', 'max:255'],
                'port' => ['required', 'integer', 'min:1', 'max:65535'],
                'username' => ['nullable', 'string', 'max:255'],
                'password' => ['nullable', 'string', 'max:255'],
                'database' => ['required', 'integer', 'min:0', 'max:15'],
                'cache_database' => ['required', 'integer', 'min:0', 'max:15'],
                'timeout' => ['required', 'numeric', 'min:0.5', 'max:30'],
                'use_for_cache' => ['boolean'], 'use_for_queue' => ['boolean'], 'use_for_session' => ['boolean'],
                'clear_password' => ['boolean'],
            ],
            'oidc' => [
                'enabled' => ['boolean'],
                'display_name' => ['required', 'string', 'max:100'],
                'button_label' => ['required', 'string', 'max:100'],
                'show_button' => ['boolean'],
                'issuer' => ['nullable', 'required_if:enabled,1', 'url', 'max:255'],
                'discovery_url' => ['nullable', 'url', 'max:255'],
                'authorization_endpoint' => ['nullable', 'url', 'max:255'],
                'token_endpoint' => ['nullable', 'url', 'max:255'],
                'userinfo_endpoint' => ['nullable', 'url', 'max:255'],
                'jwks_uri' => ['nullable', 'url', 'max:255'],
                'end_session_endpoint' => ['nullable', 'url', 'max:255'],
                'client_id' => ['nullable', 'required_if:enabled,1', 'string', 'max:255'],
                'client_secret' => ['nullable', 'string', 'max:1000'],
                'redirect_uri' => ['required', 'url', 'max:255'],
                'scopes' => ['required', 'string', 'max:255', 'regex:/(^|\s)openid(\s|$)/'],
                'pkce_enabled' => ['boolean'],
                'pkce_method' => ['required', 'in:S256,plain'],
                'token_auth_method' => ['required', 'in:client_secret_post,client_secret_basic,none'],
                'verify_ssl' => ['boolean'],
                'clock_skew' => ['required', 'integer', 'min:0', 'max:600'],
                'claim_identifier' => ['required', 'string', 'max:100'],
                'claim_email' => ['required', 'string', 'max:100'],
                'claim_name' => ['required', 'string', 'max:100'],
                'claim_username' => ['required', 'string', 'max:100'],
                'auto_link' => ['boolean'],
                'auto_link_username' => ['boolean'],
                'auto_create' => ['boolean'],
                'default_role' => ['required', Rule::in(['student', 'invigilator', 'examiner'])],
                'logout_behavior' => ['required', 'in:local,provider'],
                'extra_auth_params' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z0-9_.~=&%-]*$/'],
                'clear_client_secret' => ['boolean'],
            ],
            'exam' => [
                'heartbeat_seconds' => ['required', 'integer', 'min:10', 'max:120'],
                'default_instructions' => ['nullable', 'string', 'max:5000'],
                'violation_warning_text' => ['required', 'string', 'max:500'],
            ],
            'ai' => [
                'generation_enabled' => ['boolean'],
                'generation_provider' => ['nullable', 'required_if:generation_enabled,1', Rule::exists('ai_providers', 'key')->where('is_enabled', true)],
                'marking_enabled' => ['boolean'],
                'marking_provider' => ['nullable', 'required_if:marking_enabled,1', Rule::exists('ai_providers', 'key')->where('is_enabled', true)],
            ],
            default => abort(404),
        };
    }

    public static function dateFormats(): array
    {
        $now = now();

        return collect(['d M Y', 'd/m/Y', 'Y-m-d', 'M d, Y', 'd-m-Y'])->mapWithKeys(fn ($f) => [$f => $now->format($f)])->all();
    }

    public function edit(string $group): View
    {
        abort_unless(isset(self::GROUPS[$group]), 404);
        $values = $this->settings->group($group);
        $secrets = [];
        foreach (SettingsService::ENCRYPTED as $key) {
            [$g, $name] = explode('.', $key);
            if ($g === $group) {
                $secrets[$name] = $this->settings->hasSecret($key);
                $values[$name] = ''; // never sent to the browser
            }
        }

        return view('admin.settings.edit', [
            'group' => $group, 'groups' => self::GROUPS, 'v' => $values, 'secrets' => $secrets,
            'timezones' => DateTimeZone::listIdentifiers(), 'dateFormats' => self::dateFormats(),
            'roleLabels' => Permissions::roleLabels(),
            'aiProviders' => $group === 'ai' ? AiProvider::orderBy('id')->get() : null,
            'workerStopped' => $group === 'ai' && app(AiManager::class)->workerStopped(),
            'redisActive' => ['cache' => config('cache.default'), 'queue' => config('queue.default'), 'session' => config('session.driver')],
        ]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        abort_unless(isset(self::GROUPS[$group]), 404);
        $data = $request->validate($this->rules($group), [
            'tpl_password_reset_body.regex' => 'The password reset e-mail must contain the {link} placeholder.',
            'scopes.regex' => 'Scopes must include "openid".',
            'extra_auth_params.regex' => 'Use query-string format, e.g. prompt=login&hd=example.org.',
            'color_*.regex' => 'Enter a colour as #RRGGBB.',
            '*_provider.required_if' => 'Choose the provider to use.',
            '*_provider.exists' => 'Choose a provider that is switched on.',
        ]);
        $before = $this->settings->group($group);

        // Write-only secrets: explicit clear checkbox removes them, empty input keeps them.
        foreach (['clear_password' => 'password', 'clear_client_secret' => 'client_secret'] as $flag => $field) {
            if (! empty($data[$flag])) {
                $this->settings->forgetSecret($group.'.'.$field);
            }
            unset($data[$flag]);
        }

        if ($group === 'branding') {
            foreach (self::ASSETS as $key => $input) {
                if (in_array($key, $data['remove'] ?? [], true) && $before[$key]) {
                    Storage::disk('local')->delete($before[$key]);
                    $data[$key] = null;
                }
                if ($request->hasFile($input)) {
                    $before[$key] && Storage::disk('local')->delete($before[$key]);
                    $data[$key] = $request->file($input)->store('branding', 'local');
                }
                unset($data[$input]);
            }
            unset($data['remove']);
        }
        if ($group === 'oidc') {
            Cache::forget('oidc.discovery.'.md5((string) ($before['discovery_url'] ?: rtrim((string) $before['issuer'], '/').'/.well-known/openid-configuration')));
        }

        // Booleans missing from the request (unchecked) are false.
        foreach ($this->rules($group) as $field => $r) {
            if (in_array('boolean', (array) $r, true) && ! str_starts_with($field, 'clear_') && ! array_key_exists($field, $data)) {
                $data[$field] = false;
            }
        }

        $this->settings->setMany($group, $data, $request->user()->id);
        $after = $this->settings->group($group);
        $changed = [];
        foreach ($data as $k => $v) {
            if (($before[$k] ?? null) != ($after[$k] ?? null)) {
                $changed[$k] = in_array($group.'.'.$k, SettingsService::ENCRYPTED, true) ? '[changed]' : $after[$k];
            }
        }
        if ($changed) {
            $this->audit->log('settings.updated', null, array_intersect_key($before, $changed), $changed, self::GROUPS[$group]);
        }

        return redirect()->route('admin.settings.edit', $group)->with('success', self::GROUPS[$group].' settings saved.');
    }

    public function testMail(Request $request, MailService $mail): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email']]);
        try {
            $mail->send($data['to'], 'Test e-mail from '.config('app.name'), 'This is a test message sent at '.now()->toDateTimeString()." (UTC).\n\nIf you received it, the SMTP settings work.");
            $this->audit->log('settings.mail_test', null, [], ['ok' => true]);

            return back()->with('success', 'Test e-mail sent to '.$data['to'].'.');
        } catch (Throwable $e) {
            $this->audit->log('settings.mail_test', null, [], ['ok' => false]);

            return back()->with('error', $e->getMessage());
        }
    }

    public function testRedis(RedisDiagnostics $redis): RedirectResponse
    {
        $r = $this->settings->group('redis');
        $result = $redis->test($r);
        // Let the runtime re-probe Redis on the next request.
        Cache::store('file')->forget('redis_probe.'.md5($r['host'].':'.$r['port'].':'.$r['database']));

        return back()->with($result['ok'] ? 'success' : 'error', 'Redis: '.$result['message'].(isset($result['info']) ? ' · version '.$result['info']['version'] : ''));
    }

    public function testOidc(OidcClient $oidc): RedirectResponse
    {
        return back()->with('oidc_checks', $oidc->test());
    }
}
