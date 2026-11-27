<?php

namespace App\Domain\Accounting\Exceptions;

use RuntimeException;

class AccountingException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'accounting_error',
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
