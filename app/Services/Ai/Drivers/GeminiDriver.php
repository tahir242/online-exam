<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;

class GeminiDriver extends HttpDriver
{
    protected function authenticate(PendingRequest $http, string $secret): PendingRequest
    {
        return $http->withHeaders(['x-goog-api-key' => $secret]);
    }

    public function generate(AiRequest $request): AiResponse
    {
        $model = rawurlencode(Str::after($request->model, 'models/'));
        $json = $this->post("/models/{$model}:generateContent", [
            'systemInstruction' => ['parts' => [['text' => $request->system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $request->prompt]]]],
            'generationConfig' => [
                'maxOutputTokens' => $request->maxOutputTokens,
                'responseFormat' => ['text' => ['mimeType' => 'APPLICATION_JSON', 'schema' => $request->schema]],
            ],
        ]);
        $candidate = $json['candidates'][0] ?? null;
        $reason = $candidate['finishReason'] ?? null;
        if ($reason === 'MAX_TOKENS') {
            throw $this->truncated();
        }
        if ($candidate === null || ! in_array($reason, [null, 'STOP'], true)) {
            throw $this->refused();
        }
        $text = collect($candidate['content']['parts'] ?? [])->reject(fn ($p) => $p['thought'] ?? false)->pluck('text')->implode('');
        $usage = $json['usageMetadata'] ?? [];

        return $this->decode($text, (int) ($usage['promptTokenCount'] ?? 0),
            (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0));
    }

    public function models(): array
    {
        return collect($this->get('/models', ['pageSize' => 1000])['models'] ?? [])
            ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
            ->map(fn ($m) => Str::after($m['name'], 'models/'))->sort()->values()->all();
    }
}
