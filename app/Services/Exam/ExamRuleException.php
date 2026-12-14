<?php

namespace App\Services\Exam;

use RuntimeException;

/** A business-rule violation that is safe to show to the user. */
class ExamRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
