<?php

namespace App\Services\Auth;

use RuntimeException;
use Throwable;

class OidcException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'error', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
