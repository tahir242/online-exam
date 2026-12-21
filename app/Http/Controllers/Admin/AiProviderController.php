<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiProvider;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connection settings of the AI providers (Settings → AI). API keys are write-only: they are never
 * sent to the browser, and an empty field keeps the stored key.
 */
class AiProviderController extends Controller
{
    public function __construct(private AiManager $ai, private AuditLogger $audit) {}

    public function update(Request $request, AiProvider $provider): RedirectResponse
    {
        $prefix = "providers.{$provider->key}";
        $needsKey = AiManager::driverClass($provider->driver)::requiresApiKey();
        $data = $request->validate([
            // Hosted providers receive a key, so their address must use HTTPS.
            "{$prefix}.base_url" => ['required', 'string', 'max:255', $needsKey ? 'url:https' : 'url:http,https', $this->plainAddress(...)],
            "{$prefix}.api_key" => ['nullable', 'string', 'max:1000'],
            "{$prefix}.clear_api_key" => ['nullable', 'boolean'],
            "{$prefix}.default_model" => ['nullable', "required_if:{$prefix}.is_enabled,1", 'string', 'max:150', 'regex:/^[\w.:\/@-]+$/'],
            "{$prefix}.timeout_seconds" => ['required', 'integer', 'min:10', 'max:600'],
            "{$prefix}.is_enabled" => ['boolean'],
        ], [
            "{$prefix}.base_url.url" => $needsKey ? 'Enter a full address that starts with https://.' : 'Enter a full address that starts with http:// or https://.',
            "{$prefix}.default_model.required_if" => 'Choose a default model before switching this provider on. "Test connection" lists the models.',
            "{$prefix}.default_model.regex" => 'Enter the model identifier only, without spaces.',
        ], [
            "{$prefix}.base_url" => 'base URL', "{$prefix}.api_key" => 'API key',
            "{$prefix}.default_model" => 'default model', "{$prefix}.timeout_seconds" => 'timeout',
        ])['providers'][$provider->key];

        $before = $provider->only(['base_url', 'default_model', 'timeout_seconds', 'is_enabled']);
        $provider->fill([
            'base_url' => rtrim($data['base_url'], '/'), 'default_model' => $data['default_model'] ?? null,
            'timeout_seconds' => (int) $data['timeout_seconds'], 'is_enabled' => (bool) ($data['is_enabled'] ?? false),
            'updated_by' => $request->user()->id,
        ]);

        // A stored key is only ever sent to the host it was entered for. Otherwise anyone who can
        // edit the address could have a key they cannot read delivered to a server of their own.
        $hostChanged = self::origin($before['base_url']) !== self::origin($provider->base_url);
        $newKey = (string) ($data['api_key'] ?? '');
        $keyChange = null;
        if ($newKey !== '') {
            $provider->setSecret($newKey);
            $keyChange = '[changed]';
        } elseif ($provider->api_key && (! empty($data['clear_api_key']) || $hostChanged)) {
            $provider->setSecret(null);
            $keyChange = '[removed]';
        }
        if ($provider->is_enabled && $needsKey && ! $provider->hasSecret()) {
            throw ValidationException::withMessages(["{$prefix}.api_key" => $hostChanged && $before['base_url']
                ? 'The address changed, so enter the API key for it again.'
                : 'Enter an API key before switching this provider on.']);
        }
        if ($keyChange || $hostChanged || $before['base_url'] !== $provider->base_url) {
            $provider->fill(['last_test_ok' => null, 'last_test_message' => null, 'last_tested_at' => null, 'available_models' => null]);
        }
        $provider->save();

        [$old, $new] = AuditLogger::diff($before, $provider->only(array_keys($before)));
        if ($keyChange) {
            $new['key_status'] = $keyChange;
        }
        if ($new) {
            $this->audit->log('settings.ai_provider_updated', $provider, $old, $new, $provider->name);
        }

        return $this->back($provider)->with('success', $provider->name.' settings saved.'.($keyChange === '[removed]' ? ' The stored API key was removed.' : ''));
    }

    /** Check the saved address and key by listing the provider's models. */
    public function test(AiProvider $provider): RedirectResponse
    {
        try {
            $models = $this->ai->driver($provider)->models();
            $missing = $provider->default_model && ! in_array($provider->default_model, $models, true);
            $message = 'Connected: '.count($models).' model(s) available.'
                .($missing ? " The default model \"{$provider->default_model}\" is not one of them." : '');
            $result = ['last_test_ok' => ! $missing, 'available_models' => array_slice($models, 0, 500)];
        } catch (AiException $e) {
            $message = $e->getMessage();
            $result = ['last_test_ok' => false];
        }
        $provider->update($result + ['last_test_message' => Str::limit($message, 490), 'last_tested_at' => now()]);
        $this->audit->log('settings.ai_provider_test', $provider, [], ['ok' => $result['last_test_ok']], $provider->name);

        return $this->back($provider)->with($result['last_test_ok'] ? 'success' : 'error', $provider->name.' – '.$message);
    }

    private function back(AiProvider $provider): RedirectResponse
    {
        return redirect()->to(route('admin.settings.edit', 'ai').'#provider-'.$provider->key);
    }

    /** Refuse credentials, query strings and fragments in the address: it is shown and audited in clear. */
    private function plainAddress(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = parse_url((string) $value);
        if (! $parts || array_intersect_key($parts, ['user' => 1, 'pass' => 1, 'query' => 1, 'fragment' => 1])) {
            $fail('Enter only the address, without a user name, password or parameters.');
        }
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');

        return $scheme.'://'.strtolower($parts['host'] ?? '').':'.($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    }
}
