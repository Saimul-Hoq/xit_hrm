<?php

declare(strict_types=1);

namespace App\Exceptions;

use mysqli_sql_exception;
use RuntimeException;

/**
 * Any failure talking to the database: connecting, preparing, executing.
 *
 * The message is technical and meant for logs only. Users never see it:
 * ErrorHandler shows a generic 500 page instead.
 * The original mysqli_sql_exception is available through getPrevious().
 */
final class DatabaseException extends RuntimeException
{
    /** MySQL error code for "Duplicate entry ... for key ..." (a UNIQUE constraint fired). */
    private const MYSQL_DUPLICATE_KEY = 1062;

    /**
     * True when the failure was a UNIQUE constraint: the database-level backstop
     * against two requests creating the same value at the same moment.
     */
    public function isDuplicateKey(): bool
    {
        $previous = $this->getPrevious();

        return $previous instanceof mysqli_sql_exception && $previous->getCode() === self::MYSQL_DUPLICATE_KEY;
    }
}