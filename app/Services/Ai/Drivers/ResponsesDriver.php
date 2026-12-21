<?php

namespace App\Services\Ai\Drivers;

use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;
use Illuminate\Http\Client\PendingRequest;

/** The "Responses" API shared by OpenAI and xAI. */
abstract class ResponsesDriver extends HttpDriver
{
    protected function authenticate(PendingRequest $http, string $secret): PendingRequest
    {
        return $http->withToken($secret);
    }

    public function generate(AiRequest $request): AiResponse
    {
        $json = $this->post('/responses', [
            'model' => $request->model,
            'input' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->prompt],
            ],
            'text' => ['format' => ['type' => 'json_schema', 'name' => $request->schemaName, 'schema' => $request->schema, 'strict' => true]],
            'max_output_tokens' => $request->maxOutputTokens,
            'store' => false,
        ]);
        if (($json['status'] ?? null) === 'incomplete') {
            throw ($json['incomplete_details']['reason'] ?? null) === 'content_filter' ? $this->refused() : $this->truncated();
        }
        $content = collect($json['output'] ?? [])->where('type', 'message')->flatMap(fn ($m) => $m['content'] ?? []);
        if ($content->contains('type', 'refusal')) {
            throw $this->refused();
        }

        return $this->decode($content->where('type', 'output_text')->pluck('text')->implode(''),
            (int) ($json['usage']['input_tokens'] ?? 0), (int) ($json['usage']['output_tokens'] ?? 0));
    }

    public function models(): array
    {
        return collect($this->get('/models')['data'] ?? [])->pluck('id')->filter()->sort()->values()->all();
    }
}
