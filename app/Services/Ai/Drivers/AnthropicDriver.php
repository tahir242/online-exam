<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;
use Illuminate\Http\Client\PendingRequest;

class AnthropicDriver extends HttpDriver
{
    private const API_VERSION = '2026-10-21';

    protected function authenticate(PendingRequest $http, string $secret): PendingRequest
    {
        return $http->withHeaders(['x-api-key' => $secret, 'anthropic-version' => self::API_VERSION]);
    }

    public function generate(AiRequest $request): AiResponse
    {
        $json = $this->post('/messages', [
            'model' => $request->model,
            'max_tokens' => $request->maxOutputTokens,
            'system' => $request->system,
            'messages' => [['role' => 'user', 'content' => $request->prompt]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $request->schema]],
        ]);
        match ($json['stop_reason'] ?? null) {
            'max_tokens', 'model_context_window_exceeded' => throw $this->truncated(),
            'refusal' => throw $this->refused(),
            default => null,
        };

        return $this->decode(collect($json['content'] ?? [])->where('type', 'text')->pluck('text')->implode(''),
            (int) ($json['usage']['input_tokens'] ?? 0), (int) ($json['usage']['output_tokens'] ?? 0));
    }

    public function models(): array
    {
        return collect($this->get('/models', ['limit' => 1000])['data'] ?? [])->pluck('id')->filter()->values()->all();
    }
}
