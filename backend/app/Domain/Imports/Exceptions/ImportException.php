<?php

namespace App\Domain\Imports\Exceptions;

use RuntimeException;

final class ImportException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'import_error',
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
