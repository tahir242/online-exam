<?php

namespace App\Services\Ai;

/** Adapter for one provider API. Implementations are registered in config/ai.php. */
interface AiDriver
{
    /**
     * Ask the model for JSON that follows the request's schema.
     *
     * @throws AiException with a message that is safe to show to staff
     */
    public function generate(AiRequest $request): AiResponse;

    /**
     * Model identifiers available with the stored credentials. Costs nothing, so it doubles as the
     * connection test.
     *
     * @return list<string>
     *
     * @throws AiException
     */
    public function models(): array;

    /** Whether the provider cannot be used without an API key. */
    public static function requiresApiKey(): bool;
}
