<?php

namespace App\Services\Ai;

/** A request for structured output. */
final readonly class AiRequest
{
    /**
     * @param  array<string, mixed>  $schema  JSON Schema limited to what every provider accepts: typed
     *                                        properties, all of them required, additionalProperties false
     * @param  array<string, array{int, int}>  $itemLimits  list property (dots for nested lists) => fewest and most
     *                                                      entries, for providers that can enforce it
     */
    public function __construct(
        public string $model,
        public string $system,
        public string $prompt,
        public string $schemaName,
        public array $schema,
        public int $maxOutputTokens = 16000,
        public array $itemLimits = [],
    ) {}
}
