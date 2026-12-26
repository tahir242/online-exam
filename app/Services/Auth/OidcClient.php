<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * OpenID Connect relying party (Authorization Code flow, optional PKCE).
 *
 * Security checks performed on every login:
 *  - state (CSRF) and nonce (replay) bound to the session, single use
 *  - ID token signature verified against the provider JWKS (or client secret for HS*)
 *  - iss, aud (and azp), exp, iat/nbf with configurable clock skew
 *  - UserInfo "sub" must match the ID token "sub"
 * Identity claims are never trusted before these checks succeed.
 */
class OidcClient
{
    public const SESSION_KEY = 'oidc.flow';

    public function __construct(private SettingsService $settings, private AuditLogger $audit) {}

    public function config(): array
    {
        return $this->settings->group('oidc');
    }

    public function enabled(): bool
    {
        $c = $this->config();

        return $c['enabled'] && $c['client_id'] !== '' && ($c['issuer'] !== '' || $c['discovery_url'] !== '');
    }

    /** Endpoints from settings, completed by the discovery document. */
    public function endpoints(bool $fresh = false): array
    {
        $c = $this->config();
        $doc = [];
        $discoveryUrl = $c['discovery_url'] ?: ($c['issuer'] ? rtrim($c['issuer'], '/').'/.well-known/openid-configuration' : '');
        if ($discoveryUrl) {
            $cacheKey = 'oidc.discovery.'.md5($discoveryUrl);
            if ($fresh) {
                Cache::forget($cacheKey);
            }
            $doc = Cache::remember($cacheKey, 3600, function () use ($discoveryUrl) {
                $response = $this->http()->get($discoveryUrl);
                if (! $response->successful()) {
                    throw new RuntimeException('Discovery document could not be loaded (HTTP '.$response->status().').');
                }

                return (array) $response->json();
            });
        }

        return [
            'issuer' => $c['issuer'] ?: ($doc['issuer'] ?? ''),
            'authorization_endpoint' => $c['authorization_endpoint'] ?: ($doc['authorization_endpoint'] ?? ''),
            'token_endpoint' => $c['token_endpoint'] ?: ($doc['token_endpoint'] ?? ''),
            'userinfo_endpoint' => $c['userinfo_endpoint'] ?: ($doc['userinfo_endpoint'] ?? ''),
            'jwks_uri' => $c['jwks_uri'] ?: ($doc['jwks_uri'] ?? ''),
            'end_session_endpoint' => $c['end_session_endpoint'] ?: ($doc['end_session_endpoint'] ?? ''),
            'code_challenge_methods_supported' => $doc['code_challenge_methods_supported'] ?? [],
        ];
    }

    public function authorizationUrl(): string
    {
        $c = $this->config();
        $ep = $this->endpoints();
        if (! $ep['authorization_endpoint']) {
            throw new RuntimeException('Authorization endpoint is not configured.');
        }

        $flow = ['state' => Str::random(48), 'nonce' => Str::random(48), 'created' => time()];
        $params = [
            'response_type' => $c['response_type'] ?: 'code',
            'client_id' => $c['client_id'],
            'redirect_uri' => $c['redirect_uri'],
            'scope' => $c['scopes'] ?: 'openid',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
        ];
        if ($c['pkce_enabled']) {
            $flow['verifier'] = Str::random(64);
            $method = $c['pkce_method'] === 'plain' ? 'plain' : 'S256';
            $params['code_challenge'] = $method === 'S256'
                ? rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '=')
                : $flow['verifier'];
            $params['code_challenge_method'] = $method;
        }
        parse_str((string) $c['extra_auth_params'], $extra);
        $params = array_merge(array_diff_key((array) $extra, $params), $params);

        session()->put(self::SESSION_KEY, $flow);
        $sep = str_contains($ep['authorization_endpoint'], '?') ? '&' : '?';

        return $ep['authorization_endpoint'].$sep.http_build_query($params);
    }

    /**
     * Handle the provider callback and return the local user to sign in.
     *
     * @throws OidcException
     */
    public function handleCallback(array $query): array
    {
        $flow = session()->pull(self::SESSION_KEY);
        if (! $flow || empty($query['state']) || ! hash_equals($flow['state'], (string) $query['state'])) {
            throw new OidcException('The sign-in request has expired or is invalid. Please try again.', 'state_mismatch');
        }
        if (time() - $flow['created'] > 600) {
            throw new OidcException('The sign-in request has expired. Please try again.', 'flow_expired');
        }
        if (! empty($query['error'])) {
            throw new OidcException('The identity provider returned an error: '.Str::limit((string) ($query['error_description'] ?? $query['error']), 200), 'provider_error');
        }
        if (empty($query['code'])) {
            throw new OidcException('No authorization code was returned.', 'missing_code');
        }

        $c = $this->config();
        $ep = $this->endpoints();
        $tokens = $this->exchangeCode((string) $query['code'], $flow['verifier'] ?? null, $c, $ep);
        if (empty($tokens['id_token'])) {
            throw new OidcException('The provider did not return an ID token.', 'missing_id_token');
        }

        $claims = $this->validateIdToken($tokens['id_token'], $flow['nonce'], $c, $ep);

        if ($ep['userinfo_endpoint'] && ! empty($tokens['access_token'])) {
            $info = $this->http()->withToken($tokens['access_token'])->get($ep['userinfo_endpoint']);
            if ($info->successful()) {
                $userinfo = (array) $info->json();
                if (($userinfo['sub'] ?? null) !== ($claims['sub'] ?? null)) {
                    throw new OidcException('UserInfo subject does not match the ID token.', 'sub_mismatch');
                }
                $claims = array_merge($userinfo, $claims);
            }
        }

        $user = $this->resolveUser($claims, $c, $ep['issuer']);

        return ['user' => $user, 'id_token' => $tokens['id_token']];
    }

    private function exchangeCode(string $code, ?string $verifier, array $c, array $ep): array
    {
        $form = array_filter([
            'grant_type' => $c['grant_type'] ?: 'authorization_code',
            'code' => $code,
            'redirect_uri' => $c['redirect_uri'],
            'code_verifier' => $verifier,
        ]);
        $request = $this->http()->asForm();
        if ($c['token_auth_method'] === 'client_secret_basic') {
            $request = $request->withBasicAuth(rawurlencode($c['client_id']), rawurlencode((string) $c['client_secret']));
        } else {
            $form['client_id'] = $c['client_id'];
            if ($c['client_secret'] !== '') {
                $form['client_secret'] = $c['client_secret'];
            }
        }

        try {
            $response = $request->post($ep['token_endpoint'], $form);
        } catch (Throwable $e) {
            throw new OidcException('Could not reach the token endpoint.', 'token_unreachable', $e);
        }
        if (! $response->successful()) {
            Log::warning('OIDC token exchange failed', ['status' => $response->status(), 'error' => $response->json('error')]);
            throw new OidcException('The identity provider rejected the sign-in ('.($response->json('error') ?: 'HTTP '.$response->status()).').', 'token_rejected');
        }

        return (array) $response->json();
    }

    public function validateIdToken(string $jwt, ?string $nonce, array $c, array $ep): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new OidcException('Malformed ID token.', 'malformed_token');
        }
        $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true) ?: [];
        $alg = $header['alg'] ?? '';
        if ($alg === '' || $alg === 'none') {
            throw new OidcException('Unsigned ID tokens are not accepted.', 'unsigned_token');
        }

        JWT::$leeway = (int) $c['clock_skew'];
        try {
            if (str_starts_with($alg, 'HS')) {
                if ($c['client_secret'] === '') {
                    throw new OidcException('HMAC-signed token but no client secret configured.', 'no_secret');
                }
                $payload = JWT::decode($jwt, new Key((string) $c['client_secret'], $alg));
            } else {
                $payload = JWT::decode($jwt, $this->keySet($ep['jwks_uri'], $header['kid'] ?? null, $alg));
            }
        } catch (OidcException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new OidcException('ID token verification failed: '.$e->getMessage(), 'invalid_signature', $e);
        }

        $claims = json_decode(json_encode($payload), true);
        $issuer = rtrim((string) $ep['issuer'], '/');
        if ($issuer === '' || rtrim((string) ($claims['iss'] ?? ''), '/') !== $issuer) {
            throw new OidcException('ID token issuer is not trusted.', 'bad_issuer');
        }
        $aud = (array) ($claims['aud'] ?? []);
        if (! in_array($c['client_id'], $aud, true)) {
            throw new OidcException('ID token audience does not match this application.', 'bad_audience');
        }
        if (count($aud) > 1 && ($claims['azp'] ?? null) !== $c['client_id']) {
            throw new OidcException('ID token authorised party is invalid.', 'bad_azp');
        }
        if (empty($claims['exp'])) {
            throw new OidcException('ID token has no expiry.', 'no_exp');
        }
        if ($nonce !== null && ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new OidcException('ID token nonce mismatch.', 'bad_nonce');
        }
        if (empty($claims['sub'])) {
            throw new OidcException('ID token has no subject.', 'no_sub');
        }

        return $claims;
    }

    private function keySet(string $jwksUri, ?string $kid, string $alg): array
    {
        if (! $jwksUri) {
            throw new OidcException('JWKS URI is not configured.', 'no_jwks');
        }
        $cacheKey = 'oidc.jwks.'.md5($jwksUri);
        $load = fn () => (array) $this->http()->get($jwksUri)->throw()->json();
        $jwks = Cache::remember($cacheKey, 3600, $load);
        $keys = JWK::parseKeySet($jwks, $alg);
        if ($kid !== null && ! isset($keys[$kid])) {
            // Key rotation: refresh once.
            Cache::put($cacheKey, $jwks = $load(), 3600);
            $keys = JWK::parseKeySet($jwks, $alg);
        }

        return $keys;
    }

    private function resolveUser(array $claims, array $c, string $issuer): User
    {
        $sub = (string) data_get($claims, $c['claim_identifier'] ?: 'sub');
        $email = data_get($claims, $c['claim_email'] ?: 'email');
        $name = data_get($claims, $c['claim_name'] ?: 'name') ?: $email ?: $sub;
        $username = data_get($claims, $c['claim_username'] ?: 'preferred_username');
        $emailVerified = $claims['email_verified'] ?? true;

        $user = User::where('oidc_subject', $sub)->where(fn ($q) => $q->whereNull('oidc_issuer')->orWhere('oidc_issuer', $issuer))->first();

        if (! $user && $c['auto_link']) {
            $candidate = null;
            if ($email && $emailVerified !== false && $emailVerified !== 'false') {
                $candidate = User::where('email', $email)->first();
            }
            // Opt-in: where people choose their own username, this would hand them someone else's account.
            if (! $candidate && $username && $c['auto_link_username']) {
                $candidate = User::where('username', $username)->first();
            }
            if ($candidate && $candidate->oidc_subject === null) {
                $candidate->forceFill(['oidc_subject' => $sub, 'oidc_issuer' => $issuer])->save();
                $this->audit->log('auth.oidc_linked', $candidate, [], ['issuer' => $issuer], 'Account linked to SSO identity', $candidate->id);
                $user = $candidate;
            }
        }

        if (! $user && $c['auto_create']) {
            $user = DB::transaction(function () use ($sub, $issuer, $email, $name, $username, $c) {
                $base = Str::slug((string) ($username ?: Str::before((string) $email, '@') ?: 'user'), '.') ?: 'user';
                $candidate = $base;
                $i = 1;
                while (User::withTrashed()->where('username', $candidate)->exists()) {
                    $candidate = $base.(++$i);
                }
                $user = User::create([
                    'name' => (string) $name, 'username' => $candidate,
                    'email' => $email && ! User::where('email', $email)->exists() ? $email : null,
                    'oidc_subject' => $sub, 'oidc_issuer' => $issuer, 'is_active' => true,
                ]);
                // Never allow privilege escalation through auto-provisioning.
                $role = in_array($c['default_role'], [User::ROLE_STUDENT, User::ROLE_INVIGILATOR, User::ROLE_EXAMINER], true)
                    ? $c['default_role'] : User::ROLE_STUDENT;
                $user->assignRole($role);
                $this->audit->log('auth.oidc_provisioned', $user, [], ['role' => $role], 'Account created from SSO', $user->id);

                return $user;
            });
        }

        if (! $user) {
            throw new OidcException('No account is linked to your single sign-on identity. Please contact the examination office.', 'no_account');
        }
        if (! $user->is_active || $user->trashed()) {
            throw new OidcException('Your account is deactivated. Please contact the examination office.', 'inactive');
        }

        return $user;
    }

    /** Connection test for the settings screen. Never returns secrets. */
    public function test(): array
    {
        $checks = [];
        $c = $this->config();
        try {
            $ep = $this->endpoints(true);
            $checks[] = ['Discovery / endpoints', true, $ep['issuer'] ? 'Issuer: '.$ep['issuer'] : 'No issuer configured'];
            foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $k) {
                $checks[] = [Str::headline($k), (bool) $ep[$k], $ep[$k] ?: 'Missing'];
            }
            $checks[] = ['UserInfo endpoint', true, $ep['userinfo_endpoint'] ?: 'Not configured (optional)'];
            if ($ep['jwks_uri']) {
                $jwks = (array) $this->http()->get($ep['jwks_uri'])->throw()->json();
                $checks[] = ['Signing keys (JWKS)', ! empty($jwks['keys']), count($jwks['keys'] ?? []).' key(s) published'];
            }
            if ($c['pkce_enabled'] && $ep['code_challenge_methods_supported'] && ! in_array($c['pkce_method'], $ep['code_challenge_methods_supported'], true)) {
                $checks[] = ['PKCE', false, 'Provider does not advertise '.$c['pkce_method']];
            }
        } catch (Throwable $e) {
            $checks[] = ['Provider reachable', false, Str::limit($e->getMessage(), 200)];
        }
        $checks[] = ['Client ID', $c['client_id'] !== '', $c['client_id'] !== '' ? 'Configured' : 'Missing'];
        $checks[] = ['Redirect URI', filter_var($c['redirect_uri'], FILTER_VALIDATE_URL) !== false, $c['redirect_uri']];

        return $checks;
    }

    private function http(): PendingRequest
    {
        return Http::timeout(10)->acceptJson()->withOptions(['verify' => (bool) $this->config()['verify_ssl']]);
    }
}
