<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Database-backed application settings with defaults, caching and encryption of secrets.
 * Secrets (SMTP / Redis passwords, OIDC client secret) are encrypted with the APP_KEY and are
 * never returned to the browser – forms show "unchanged" placeholders instead.
 */
class SettingsService
{
    public const CACHE_KEY = 'app_settings.v1';

    public const ENCRYPTED = ['mail.password', 'redis.password', 'oidc.client_secret'];

    private ?array $loaded = null;

    public static function defaults(): array
    {
        return [
            'general' => [
                'app_name' => config('app.name'),
                'app_description' => 'Online and on-site examination management',
                'organization' => config('examination.organization'),
                'app_url' => config('app.url'),
                'timezone' => config('examination.display_timezone', 'UTC'),
                'date_format' => 'd M Y',
                'time_format' => 'h:i A',
                'default_language' => 'en',
                'pagination' => 25,
                'maintenance_mode' => false,
                'maintenance_message' => 'The system is under maintenance. Please try again later.',
                'session_timeout' => 120,
            ],
            'branding' => [
                ...config('examination.branding'),
                'logo_path' => null,
                'login_logo_path' => null,
                'favicon_path' => null,
                'login_background_path' => null,
                'custom_css' => '',
                'email_app_name' => config('app.name'),
            ],
            'mail' => [
                'enabled' => false,
                'host' => '',
                'port' => 587,
                'username' => '',
                'password' => '',
                'encryption' => 'tls',
                'from_email' => '',
                'from_name' => config('app.name'),
                'reply_to' => '',
                'timeout' => 15,
                'tpl_password_reset_subject' => 'Reset your password',
                'tpl_password_reset_body' => "Hello {name},\n\nWe received a request to reset your password. Use the link below within {expires} minutes:\n\n{link}\n\nIf you did not request this, you can ignore this e-mail.",
                'tpl_account_created_subject' => 'Your examination account',
                'tpl_account_created_body' => "Hello {name},\n\nAn account has been created for you.\nUsername: {username}\nSign in at: {url}\n\nPlease use the 'Forgot password' link to set your password if you were not given one.",
                'tpl_result_published_subject' => 'Your result is available',
                'tpl_result_published_body' => "Hello {name},\n\nThe result for {exam} has been published. Sign in to view it: {url}",
            ],
            'redis' => [
                'host' => '127.0.0.1',
                'port' => 6379,
                'username' => '',
                'password' => '',
                'database' => 0,
                'cache_database' => 1,
                'timeout' => 2,
                'use_for_cache' => false,
                'use_for_queue' => false,
                'use_for_session' => false,
            ],
            'oidc' => [
                'enabled' => false,
                'provider_name' => 'oidc',
                'display_name' => 'Single Sign-On',
                'button_label' => 'Sign in with SSO',
                'show_button' => true,
                'issuer' => '',
                'discovery_url' => '',
                'authorization_endpoint' => '',
                'token_endpoint' => '',
                'userinfo_endpoint' => '',
                'jwks_uri' => '',
                'end_session_endpoint' => '',
                'client_id' => '',
                'client_secret' => '',
                'redirect_uri' => rtrim((string) config('app.url'), '/').'/auth/oidc/callback',
                'scopes' => 'openid profile email',
                'response_type' => 'code',
                'grant_type' => 'authorization_code',
                'pkce_enabled' => true,
                'pkce_method' => 'S256',
                'token_auth_method' => 'client_secret_post',
                'verify_ssl' => true,
                'clock_skew' => 60,
                'claim_identifier' => 'sub',
                'claim_email' => 'email',
                'claim_name' => 'name',
                'claim_username' => 'preferred_username',
                'auto_link' => true,
                'auto_link_username' => false,
                'auto_create' => false,
                'default_role' => 'student',
                'logout_behavior' => 'local',
                'extra_auth_params' => '',
            ],
            'ai' => [
                // Provider keys (ai_providers.key). Connection details and API keys live in that table.
                'generation_enabled' => false,
                'generation_provider' => '',
                'marking_enabled' => false,
                'marking_provider' => '',
            ],
            'exam' => [
                'heartbeat_seconds' => config('examination.exam.heartbeat_seconds', 30),
                'default_duration_minutes' => config('examination.exam.default_duration_minutes', 60),
                'default_instructions' => "Read each question carefully.\nYour answers are saved automatically as you work.\nChoosing an answer marks the question for review (blue). Press \"Save & Next\" or \"Save All Reviewed\" to save it (green) – answers still marked for review when the exam ends are NOT scored.\nDo not refresh or close the browser unnecessarily; if you are disconnected, sign in again and continue.\nThe exam is submitted automatically when the time runs out.",
                'violation_warning_text' => 'You left the examination window. This has been recorded and may be reviewed by the invigilator.',
            ],
        ];
    }

    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $stored = [];
        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return Setting::query()->get(['key', 'value', 'is_encrypted'])
                    ->mapWithKeys(fn (Setting $s) => [$s->key => ['v' => $s->value, 'e' => $s->is_encrypted]])
                    ->all();
            });
        } catch (Throwable $e) {
            Log::warning('Settings could not be loaded, using defaults.', ['error' => $e->getMessage()]);
        }

        $merged = self::defaults();
        foreach ($stored as $key => $row) {
            $value = $row['v'];
            if ($row['e'] && $value !== null && $value !== '') {
                try {
                    $value = Crypt::decryptString($value);
                } catch (Throwable) {
                    $value = '';
                }
            }
            $default = Arr::get($merged, $key);
            Arr::set($merged, $key, $this->cast($value, $default));
        }

        return $this->loaded = $merged;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->all(), $key, $default);
    }

    public function group(string $group): array
    {
        return $this->all()[$group] ?? [];
    }

    /** Persist several settings of one group. Empty secret values keep the stored secret. */
    public function setMany(string $group, array $values, ?int $userId = null): void
    {
        foreach ($values as $name => $value) {
            $key = $group.'.'.$name;
            $encrypted = in_array($key, self::ENCRYPTED, true);
            if ($encrypted && ($value === null || $value === '')) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (is_array($value)) {
                $value = json_encode($value);
            }
            Setting::updateOrCreate(['key' => $key], [
                'group' => $group,
                'value' => $encrypted ? Crypt::encryptString((string) $value) : $value,
                'is_encrypted' => $encrypted,
                'updated_by' => $userId,
            ]);
        }
        $this->flush();
    }

    public function forgetSecret(string $key): void
    {
        Setting::where('key', $key)->delete();
        $this->flush();
    }

    public function hasSecret(string $key): bool
    {
        return (string) $this->get($key) !== '';
    }

    public function flush(): void
    {
        $this->loaded = null;
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
        }
    }

    private function cast(mixed $value, mixed $default): mixed
    {
        return match (true) {
            is_bool($default) => in_array($value, ['1', 1, true, 'true', 'on'], true),
            is_int($default) => (int) $value,
            is_float($default) => (float) $value,
            default => $value,
        };
    }
}
