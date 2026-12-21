<?php

namespace App\Services\Ai\Drivers;

use App\Models\AiProvider;
use App\Services\Ai\AiDriver;
use App\Services\Ai\AiException;
use App\Services\Ai\AiResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Shared HTTP handling: credentials, time limits and error messages that are safe to show. */
abstract class HttpDriver implements AiDriver
{
    public function __construct(protected AiProvider $provider) {}

    public static function requiresApiKey(): bool
    {
        return true;
    }

    /** Add the provider's authentication headers. */
    abstract protected function authenticate(PendingRequest $http, string $secret): PendingRequest;

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    protected function post(string $path, array $body): array
    {
        return $this->send('post', $path, $body, $this->provider->timeout_seconds);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    protected function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query, min(20, $this->provider->timeout_seconds));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data, int $timeout): array
    {
        $name = $this->provider->name;
        $secret = $this->provider->secret();
        if ($secret === '' && static::requiresApiKey()) {
            throw new AiException("{$name}: no API key is stored.");
        }
        // Redirects are not followed, so credentials only ever reach the configured host.
        $http = Http::baseUrl(rtrim($this->provider->base_url, '/'))->acceptJson()->asJson()
            ->connectTimeout(min(10, $timeout))->timeout($timeout)->withoutRedirecting();
        if ($secret !== '') {
            $http = $this->authenticate($http, $secret);
        }

        try {
            $response = $method === 'get' ? $http->get($path, $data) : $http->post($path, $data);
        } catch (ConnectionException $e) {
            throw new AiException(str_contains($e->getMessage(), 'timed out')
                ? "{$name} did not answer within {$timeout} seconds."
                : "{$name} could not be reached at {$this->provider->base_url}.");
        }
        if (! $response->successful()) {
            throw new AiException($this->errorMessage($response, $secret));
        }
        $json = $response->json();
        if (! is_array($json)) {
            throw new AiException("{$name} returned an unexpected reply. Check the base URL.");
        }

        return $json;
    }

    private function errorMessage(Response $response, string $secret): string
    {
        $name = $this->provider->name;
        $status = $response->status();
        $message = match (true) {
            in_array($status, [401, 403], true) => "{$name} refused the API key (HTTP {$status}).",
            $status === 429 => "{$name} reports that the rate limit or credit is used up (HTTP 429). Try again later.",
            $status >= 500 => "{$name} is temporarily unavailable (HTTP {$status}). Try again later.",
            $status >= 300 && $status < 400 => "{$name} answered with a redirect (HTTP {$status}). Check the base URL.",
            default => "{$name} rejected the request (HTTP {$status}).",
        };
        // Authentication errors may quote part of the key, so their details are left out.
        if (in_array($status, [400, 404, 422], true)) {
            $error = $response->json('error.message') ?? $response->json('error');
            if (is_string($error) && $error !== '') {
                $message .= ' '.Str::limit(Str::squish($secret === '' ? $error : str_replace($secret, '[key]', $error)), 250);
            }
        }

        return $message;
    }

    /** Decode the model's JSON text. */
    protected function decode(string $text, int $inputTokens, int $outputTokens): AiResponse
    {
        // Some local models wrap JSON in a Markdown code fence.
        $data = json_decode(preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $text), true);
        if (! is_array($data)) {
            throw new AiException("{$this->provider->name} did not return valid structured data. Try again or choose a more capable model.");
        }

        return new AiResponse($data, $inputTokens, $outputTokens);
    }

    protected function truncated(): AiException
    {
        return new AiException("{$this->provider->name} stopped before the answer was complete (output limit reached).");
    }

    protected function refused(): AiException
    {
        return new AiException("{$this->provider->name} declined to answer this request.");
    }
}
