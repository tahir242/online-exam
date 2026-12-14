<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use PDOException;
use Throwable;

/** Recognises "the database cannot be reached" failures so they can be shown as a friendly 503 page. */
final class DatabaseErrors
{
    /** MySQL/MariaDB client and server codes for refused, lost or rejected connections. */
    private const CONNECTION_CODES = [1040, 1044, 1045, 1049, 1129, 1130, 2002, 2003, 2005, 2006, 2013];

    private const CONNECTION_PHRASES = ['connection refused', 'server has gone away', 'no such host', 'getaddrinfo',
        'lost connection', 'connection timed out', 'too many connections', 'access denied for user', 'unknown database'];

    public static function isConnectionFailure(Throwable $e): bool
    {
        for ($x = $e; $x; $x = $x->getPrevious()) {
            if (! $x instanceof QueryException && ! $x instanceof PDOException) {
                continue;
            }
            $code = (int) ($x->errorInfo[1] ?? 0);
            if (in_array($code, self::CONNECTION_CODES, true) || in_array((int) $x->getCode(), self::CONNECTION_CODES, true)) {
                return true;
            }
            $message = mb_strtolower($x->getMessage());
            foreach (self::CONNECTION_PHRASES as $phrase) {
                if (str_contains($message, $phrase)) {
                    return true;
                }
            }
        }

        return false;
    }
}
