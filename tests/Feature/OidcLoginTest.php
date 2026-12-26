<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Single sign-on against a faked provider whose ID tokens carry real signatures. */
class OidcLoginTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    private const ISSUER = 'https://idp.test';

    private string $signingKey;

    /** @var array<string, string> */
    private array $tokenReply = [];

    /** @var array<string, mixed> */
    private array $userinfoReply = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $pair = sodium_crypto_sign_keypair();
        $this->signingKey = base64_encode(sodium_crypto_sign_secretkey($pair));
        $this->configure(['enabled' => true, 'issuer' => self::ISSUER, 'client_id' => 'exam-app', 'client_secret' => 'test-secret']);
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/authorize',
                'token_endpoint' => self::ISSUER.'/token',
                'userinfo_endpoint' => self::ISSUER.'/userinfo',
                'jwks_uri' => self::ISSUER.'/jwks',
            ]),
            self::ISSUER.'/jwks' => Http::response(['keys' => [[
                'kty' => 'OKP', 'crv' => 'Ed25519', 'alg' => 'EdDSA', 'use' => 'sig', 'kid' => 'k1',
                'x' => JWT::urlsafeB64Encode(sodium_crypto_sign_publickey($pair)),
            ]]]),
            self::ISSUER.'/token' => fn () => Http::response($this->tokenReply),
            self::ISSUER.'/userinfo' => fn () => Http::response($this->userinfoReply),
        ]);
    }

    public function test_sign_in_links_the_account_and_sends_the_pkce_verifier(): void
    {
        $student = $this->makeUser(User::ROLE_STUDENT, ['email' => 'sara@example.test']);
        $flow = $this->startFlow();

        $this->finishFlow($flow)->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($student);
        $this->assertSame('subject-1', $student->fresh()->oidc_subject);
        $this->assertSame('S256', $flow['code_challenge_method']);
        Http::assertSent(fn (Request $r) => $r->url() === self::ISSUER.'/token' && $r['code'] === 'auth-code'
            && JWT::urlsafeB64Encode(hash('sha256', $r['code_verifier'], true)) === $flow['code_challenge']);
    }

    public function test_a_callback_works_only_once_and_only_with_the_issued_state(): void
    {
        $this->makeUser(User::ROLE_STUDENT, ['email' => 'sara@example.test']);
        $flow = $this->startFlow();
        $this->finishFlow(['state' => 'forged'] + $flow)->assertRedirect(route('login'));
        $this->finishFlow($flow)->assertRedirect(route('login'));

        $this->assertRejected('state_mismatch');
        Http::assertNotSent(fn (Request $r) => $r->url() === self::ISSUER.'/token');
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('untrustedClaims')]
    public function test_untrusted_id_tokens_are_rejected(array $claims, string $reason): void
    {
        $this->makeUser(User::ROLE_STUDENT, ['email' => 'sara@example.test']);
        $this->finishFlow($this->startFlow(), $claims)->assertRedirect(route('login'));

        $this->assertRejected($reason);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function untrustedClaims(): array
    {
        return [
            'other issuer' => [['iss' => 'https://evil.test'], 'bad_issuer'],
            'other audience' => [['aud' => 'another-app'], 'bad_audience'],
            'other authorised party' => [['aud' => ['exam-app', 'another-app'], 'azp' => 'another-app'], 'bad_azp'],
            'replayed nonce' => [['nonce' => 'old'], 'bad_nonce'],
            'expired' => [['exp' => 1], 'invalid_signature'],
            'no expiry' => [['exp' => null], 'no_exp'],
        ];
    }

    public function test_tokens_signed_with_another_key_or_unsigned_are_rejected(): void
    {
        $this->makeUser(User::ROLE_STUDENT, ['email' => 'sara@example.test']);
        $this->signingKey = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->finishFlow($this->startFlow());
        $this->assertRejected('invalid_signature');

        $unsigned = JWT::urlsafeB64Encode('{"alg":"none"}').'.'.JWT::urlsafeB64Encode('{"sub":"subject-1"}').'.';
        $this->finishFlow($this->startFlow(), idToken: $unsigned);
        $this->assertRejected('unsigned_token');
    }

    public function test_userinfo_for_another_subject_is_rejected(): void
    {
        $this->makeUser(User::ROLE_STUDENT, ['email' => 'sara@example.test']);
        $this->finishFlow($this->startFlow(), userinfo: ['sub' => 'someone-else']);

        $this->assertRejected('sub_mismatch');
    }

    public function test_unknown_and_inactive_users_cannot_sign_in(): void
    {
        $this->finishFlow($this->startFlow());
        $this->assertRejected('no_account');

        $this->makeUser(User::ROLE_STUDENT, ['email' => 'sara@example.test', 'is_active' => false]);
        $this->finishFlow($this->startFlow());
        $this->assertRejected('inactive');
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('unprovenIdentities')]
    public function test_an_unproven_identity_is_never_linked_to_an_account(array $claims): void
    {
        $admin = $this->makeUser(User::ROLE_SUPER_ADMIN, ['username' => 'admin', 'email' => 'admin@example.test']);
        $this->finishFlow($this->startFlow(), $claims);

        $this->assertRejected('no_account');
        $this->assertNull($admin->fresh()->oidc_subject);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function unprovenIdentities(): array
    {
        return [
            'same username, other e-mail' => [['preferred_username' => 'admin']],
            'same username, no e-mail' => [['preferred_username' => 'admin', 'email' => null]],
            'unverified e-mail' => [['email' => 'admin@example.test', 'email_verified' => 'false']],
        ];
    }

    public function test_usernames_link_accounts_only_when_the_setting_is_on(): void
    {
        $this->configure(['auto_link_username' => true]);
        $student = $this->makeUser(User::ROLE_STUDENT, ['username' => 'sara', 'email' => 'other@example.test']);
        $this->finishFlow($this->startFlow(), ['email_verified' => false])->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($student);
        $this->assertSame('subject-1', $student->fresh()->oidc_subject);
    }

    public function test_provisioned_accounts_never_get_an_administrative_role(): void
    {
        $this->configure(['auto_create' => true, 'default_role' => User::ROLE_SUPER_ADMIN]);
        $this->finishFlow($this->startFlow())->assertRedirect(route('student.dashboard'));

        $this->assertSame([User::ROLE_STUDENT], User::where('oidc_subject', 'subject-1')->sole()->getRoleNames()->all());
    }

    /** @param array<string, mixed> $values */
    private function configure(array $values): void
    {
        app(SettingsService::class)->setMany('oidc', $values);
    }

    /** @return array<string, string> the query sent to the provider */
    private function startFlow(): array
    {
        $location = $this->get(route('auth.oidc.redirect'))->assertRedirectContains(self::ISSUER.'/authorize')->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * @param  array<string, string>  $flow
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $userinfo
     */
    private function finishFlow(array $flow, array $claims = [], array $userinfo = ['sub' => 'subject-1'], ?string $idToken = null): TestResponse
    {
        $idToken ??= JWT::encode(array_filter($claims + [
            'iss' => self::ISSUER, 'aud' => 'exam-app', 'sub' => 'subject-1', 'nonce' => $flow['nonce'], 'iat' => time(), 'exp' => time() + 300,
            'email' => 'sara@example.test', 'name' => 'Sara Example', 'preferred_username' => 'sara',
        ]), $this->signingKey, 'EdDSA', 'k1');
        $this->tokenReply = ['id_token' => $idToken, 'access_token' => 'access'];
        $this->userinfoReply = $userinfo;

        return $this->get(route('auth.oidc.callback', ['code' => 'auth-code', 'state' => $flow['state']]));
    }

    private function assertRejected(string $reason): void
    {
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.oidc_failed', 'new_values->reason' => $reason]);
    }
}
