<?php

namespace Tests\Feature;

use App\Models\AiProvider;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiRequest;
use App\Services\SettingsService;
use Database\Seeders\AiProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsExams;
use Tests\TestCase;

/** Provider settings, secrets, the connection test and the request each adapter sends. */
class AiProviderSettingsTest extends TestCase
{
    use BuildsExams, RefreshDatabase;

    private const SECRET = 'sk-very-secret-value-123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Http::preventStrayRequests();
    }

    private function save(AiProvider $provider, array $values): TestResponse
    {
        return $this->put(route('admin.settings.ai.update', $provider), ['providers' => [$provider->key => $values + [
            'base_url' => $provider->base_url, 'default_model' => $provider->default_model, 'timeout_seconds' => 60, 'is_enabled' => 0,
        ]]]);
    }

    public function test_migration_adds_the_initial_providers_switched_off(): void
    {
        $this->assertEqualsCanonicalizing(['ollama', 'openai', 'anthropic', 'gemini', 'grok'], AiProvider::pluck('key')->all());
        $this->assertSame(0, AiProvider::where('is_enabled', true)->count());

        AiProvider::where('key', 'openai')->update(['base_url' => 'https://proxy.test/v1']);
        $this->seed(AiProviderSeeder::class);
        $this->assertSame(5, AiProvider::count());
        $this->assertSame('https://proxy.test/v1', AiProvider::firstWhere('key', 'openai')->base_url);
    }

    public function test_api_key_is_encrypted_and_never_shown_or_logged(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $provider = AiProvider::firstWhere('key', 'openai');
        $this->save($provider, ['api_key' => self::SECRET, 'default_model' => 'model-x', 'is_enabled' => 1])->assertSessionHasNoErrors();

        $provider->refresh();
        $this->assertTrue($provider->is_enabled);
        $this->assertSame(self::SECRET, Crypt::decryptString($provider->getRawOriginal('api_key')));
        $this->assertStringNotContainsString('api_key', $provider->toJson());
        $this->assertStringNotContainsString(self::SECRET, AuditLog::all()->toJson());
        $this->get(route('admin.settings.edit', 'ai'))->assertOk()->assertDontSee(self::SECRET)
            ->assertDontSee($provider->getRawOriginal('api_key'))->assertSee('stored – leave blank to keep');

        // An empty field keeps the key; the checkbox removes it.
        $this->save($provider, ['is_enabled' => 1]);
        $this->assertSame(self::SECRET, $provider->refresh()->secret());
        $this->save($provider, ['clear_api_key' => 1]);
        $this->assertFalse($provider->refresh()->hasSecret());
    }

    public function test_validation_failure_does_not_flash_the_api_key(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $this->from(route('admin.settings.edit', 'ai'));
        $this->followingRedirects();
        $this->save(AiProvider::firstWhere('key', 'openai'), ['api_key' => self::SECRET, 'timeout_seconds' => 1])
            ->assertOk()->assertDontSee(self::SECRET);
        $this->assertStringNotContainsString(self::SECRET, json_encode(session()->all()));
    }

    public function test_stored_key_is_not_sent_to_a_changed_host(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $provider = AiProvider::factory()->hosted('openai', self::SECRET)->create();
        $this->save($provider, ['base_url' => 'https://attacker.test/v1', 'is_enabled' => 1])
            ->assertSessionHasErrors("providers.{$provider->key}.api_key");
        $this->assertSame('https://ai.test/v1', $provider->refresh()->base_url);

        $this->save($provider, ['base_url' => 'https://attacker.test/v1'])->assertSessionHasNoErrors();
        $this->assertFalse($provider->refresh()->hasSecret());
    }

    public function test_hosted_providers_need_https_a_key_and_a_model(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $openai = AiProvider::firstWhere('key', 'openai');
        $this->save($openai, ['base_url' => 'http://api.openai.test/v1'])->assertSessionHasErrors('providers.openai.base_url');
        $this->save($openai, ['base_url' => 'https://user:pass@api.openai.test/v1'])->assertSessionHasErrors('providers.openai.base_url');
        $this->save($openai, ['default_model' => 'm', 'is_enabled' => 1])->assertSessionHasErrors('providers.openai.api_key');
        $this->save($openai, ['default_model' => '', 'api_key' => 'k', 'is_enabled' => 1])->assertSessionHasErrors('providers.openai.default_model');

        // Ollama needs neither HTTPS nor a key.
        $ollama = AiProvider::firstWhere('key', 'ollama');
        $this->save($ollama, ['default_model' => 'llama:3b', 'is_enabled' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($ollama->refresh()->is_enabled);
    }

    public function test_a_stopped_worker_is_pointed_out(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        config(['queue.default' => 'database']);
        $job = fn (int $minutes, ?int $reserved = null) => DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'reserved_at' => $reserved, 'available_at' => now()->subMinutes($minutes)->timestamp, 'created_at' => now()->subMinutes($minutes)->timestamp]);
        $page = fn () => $this->get(route('admin.settings.edit', 'ai'))->assertOk();

        $job(1);
        $page()->assertDontSee('nothing is processing them');
        $job(10);
        $page()->assertSee('nothing is processing them');
        $job(10, now()->subMinute()->timestamp);
        $page()->assertDontSee('nothing is processing them');
    }

    public function test_only_settings_managers_reach_the_settings(): void
    {
        $provider = AiProvider::firstWhere('key', 'openai');
        foreach ([User::ROLE_COORDINATOR, User::ROLE_EXAMINER, User::ROLE_STUDENT] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->get(route('admin.settings.edit', 'ai'))->assertForbidden();
            $this->save($provider, ['api_key' => 'x'])->assertForbidden();
            $this->post(route('admin.settings.ai.test', $provider))->assertForbidden();
        }
    }

    public function test_features_need_an_enabled_provider(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $this->put(route('admin.settings.update', 'ai'), ['generation_enabled' => 1, 'generation_provider' => 'openai'])->assertSessionHasErrors('generation_provider');
        $provider = AiProvider::factory()->create();
        $this->put(route('admin.settings.update', 'ai'), ['generation_enabled' => 1, 'generation_provider' => $provider->key])->assertSessionHasNoErrors();

        $ai = app(AiManager::class);
        $this->assertTrue($ai->available(AiManager::GENERATION));
        $this->assertFalse($ai->available(AiManager::MARKING));
        $provider->update(['is_enabled' => false]);
        $this->assertFalse($ai->available(AiManager::GENERATION));
        $this->assertFalse(app(SettingsService::class)->get('ai.marking_enabled'));
    }

    public function test_connection_test_stores_the_models_found(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $provider = AiProvider::factory()->create(['default_model' => 'b:1']);
        Http::fake(['ai.test/api/tags' => Http::response(['models' => [['name' => 'b:1'], ['name' => 'a:1']]])]);
        $this->post(route('admin.settings.ai.test', $provider))->assertSessionHas('success');
        $this->assertSame(['a:1', 'b:1'], $provider->refresh()->available_models);
        $this->assertTrue($provider->last_test_ok);

        $provider->update(['default_model' => 'gone']);
        $this->post(route('admin.settings.ai.test', $provider))->assertSessionHas('error');
        $this->assertFalse($provider->refresh()->last_test_ok);
    }

    public function test_connection_errors_do_not_reveal_the_key(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $provider = AiProvider::factory()->hosted('openai', self::SECRET)->create();
        Http::fakeSequence()->push(['error' => ['message' => 'Incorrect API key provided: sk-very****123']], 401)
            ->push(['error' => ['message' => 'Bad key '.self::SECRET]], 400);
        foreach (['HTTP 401', 'HTTP 400'] as $expected) {
            $this->post(route('admin.settings.ai.test', $provider));
            $message = $provider->refresh()->last_test_message;
            $this->assertStringContainsString($expected, $message);
            $this->assertStringNotContainsString('sk-very', $message);
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: array, 3: callable(Request): bool}> */
    public static function drivers(): array
    {
        $json = '{"ok":true}';

        return [
            'openai' => ['openai', '/responses', ['status' => 'completed', 'output' => [['type' => 'reasoning'], ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $json]]]], 'usage' => ['input_tokens' => 5, 'output_tokens' => 7]],
                fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-test-secret') && $r['text']['format']['strict'] === true && $r['text']['format']['schema']['type'] === 'object' && $r['store'] === false],
            'grok' => ['grok', '/responses', ['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $json]]]], 'usage' => ['input_tokens' => 5, 'output_tokens' => 7]],
                fn (Request $r) => $r->hasHeader('Authorization', 'Bearer sk-test-secret') && $r['input'][1]['content'] === 'prompt'],
            'anthropic' => ['anthropic', '/messages', ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $json]], 'usage' => ['input_tokens' => 5, 'output_tokens' => 7]],
                fn (Request $r) => $r->hasHeader('x-api-key', 'sk-test-secret') && $r->hasHeader('anthropic-version') && $r['output_config']['format']['type'] === 'json_schema' && $r['system'] === 'system'],
            'gemini' => ['gemini', '/models/test-model:generateContent', ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $json]]]]], 'usageMetadata' => ['promptTokenCount' => 5, 'candidatesTokenCount' => 3, 'thoughtsTokenCount' => 4]],
                fn (Request $r) => $r->hasHeader('x-goog-api-key', 'sk-test-secret') && ! str_contains($r->url(), 'sk-test-secret') && $r['generationConfig']['responseFormat']['text']['schema']['type'] === 'object'],
            'ollama' => ['ollama', '/api/chat', ['done_reason' => 'stop', 'message' => ['content' => "```json\n{$json}\n```"], 'prompt_eval_count' => 5, 'eval_count' => 7],
                fn (Request $r) => $r['stream'] === false && $r['format']['type'] === 'object'],
        ];
    }

    #[DataProvider('drivers')]
    public function test_adapters_send_the_schema_and_read_the_answer(string $driver, string $path, array $reply, callable $check): void
    {
        $provider = AiProvider::factory()->hosted($driver)->create();
        Http::fake(['*' => Http::response($reply)]);
        $response = app(AiManager::class)->driver($provider)->generate(new AiRequest('test-model', 'system', 'prompt', 'test', ['type' => 'object', 'properties' => []]));

        $this->assertSame(['ok' => true], $response->data);
        $this->assertSame([5, 7], [$response->inputTokens, $response->outputTokens]);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === 'https://ai.test/v1'.$path && $check($r));
    }

    public function test_truncated_refused_and_invalid_answers_are_errors(): void
    {
        $provider = AiProvider::factory()->hosted('anthropic')->create();
        $cases = [
            'output limit' => ['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"ok":']]],
            'declined' => ['stop_reason' => 'refusal', 'content' => []],
            'structured data' => ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Sorry']]],
        ];
        $sequence = Http::fakeSequence();
        foreach ($cases as $reply) {
            $sequence->push($reply);
        }
        foreach (array_keys($cases) as $expected) {
            try {
                app(AiManager::class)->driver($provider)->generate(new AiRequest('m', 's', 'p', 'n', []));
                $this->fail('No exception for: '.$expected);
            } catch (AiException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }
}
