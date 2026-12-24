<?php

namespace Tests\Unit;

use App\Support\DatabaseErrors;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DatabaseErrorsTest extends TestCase
{
    public function test_connection_code_is_recognised(): void
    {
        $e = new PDOException('Any message', 2002);

        $this->assertTrue(DatabaseErrors::isConnectionFailure($e));
    }

    public function test_connection_message_is_recognised_in_any_case(): void
    {
        $e = new PDOException('Connection REFUSED');

        $this->assertTrue(DatabaseErrors::isConnectionFailure($e));
    }

    public function test_other_database_errors_are_not_connection_failures(): void
    {
        $e = new PDOException('Duplicate Entry', 1062);

        $this->assertFalse(DatabaseErrors::isConnectionFailure($e));
    }

    public function test_driver_code_in_error_info_is_recognised(): void
    {
        $e = new PDOException('Any message');
        $e->errorInfo = ['HY000', 2006, 'Any message'];

        $this->assertTrue(DatabaseErrors::isConnectionFailure($e));
    }

    public function test_wrapped_connection_failure_is_recognised(): void
    {
        $previous = new PDOException('Any message', 2002);
        $e = new RuntimeException('Could not load the exam', 0, $previous);

        $this->assertTrue(DatabaseErrors::isConnectionFailure($e));
    }

    public function test_non_database_exceptions_are_ignored(): void
    {
        $e = new RuntimeException('Connection REFUSED');

        $this->assertFalse(DatabaseErrors::isConnectionFailure($e));
    }
}
