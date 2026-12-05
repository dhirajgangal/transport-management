<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;
use PDOException;
use Throwable;

/** Concurrent posts of one key collide or deadlock; the whole transaction is run again. */
trait RetriesContention
{
    private function retryContention(callable $work): mixed
    {
        return retry(
            10,
            $work,
            fn (int $attempt): int => random_int(5, 25) * $attempt,
            fn (Throwable $e): bool => $e instanceof UniqueConstraintViolationException
                || $this->isDeadlock($e),
        );
    }

    private function isDeadlock(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException && ($cause->errorInfo[1] ?? null) === 1213) {
                return true;
            }
        }

        return false;
    }
}
