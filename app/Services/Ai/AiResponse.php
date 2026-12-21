<?php

namespace App\Services\Ai;

final readonly class AiResponse
{
    /** @param  array<string, mixed>  $data  decoded JSON; callers must still check it */
    public function __construct(public array $data, public int $inputTokens = 0, public int $outputTokens = 0) {}
}
