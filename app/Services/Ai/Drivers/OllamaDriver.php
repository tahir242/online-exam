<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;
use Illuminate\Http\Client\PendingRequest;

/** Ollama on this server or the local network. A key is only needed behind an authenticating proxy. */
class OllamaDriver extends HttpDriver
{
    /** Ollama silently shortens prompts that exceed its (small) default context. */
    private const CONTEXT_TOKENS = 16384;

    private const MAX_OUTPUT_TOKENS = 8192;

    public static function requiresApiKey(): bool
    {
        return false;
    }

    protected function authenticate(PendingRequest $http, string $secret): PendingRequest
    {
        return $http->withToken($secret);
    }

    public function generate(AiRequest $request): AiResponse
    {
        // Small models may return empty or incomplete lists; the format can rule that out.
        $schema = $request->schema;
        foreach ($request->itemLimits as $property => [$fewest, $most]) {
            $path = 'properties.'.str_replace('.', '.items.properties.', $property);
            data_set($schema, "{$path}.minItems", $fewest);
            data_set($schema, "{$path}.maxItems", $most);
        }
        $json = $this->post('/api/chat', [
            'model' => $request->model,
            'stream' => false,
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->prompt],
            ],
            'format' => $schema,
            'options' => ['num_ctx' => self::CONTEXT_TOKENS, 'num_predict' => min($request->maxOutputTokens, self::MAX_OUTPUT_TOKENS)],
        ]);
        if (($json['done_reason'] ?? null) === 'length') {
            throw $this->truncated();
        }

        return $this->decode((string) ($json['message']['content'] ?? ''),
            (int) ($json['prompt_eval_count'] ?? 0), (int) ($json['eval_count'] ?? 0));
    }

    public function models(): array
    {
        return collect($this->get('/api/tags')['models'] ?? [])->pluck('name')->filter()->sort()->values()->all();
    }
}
