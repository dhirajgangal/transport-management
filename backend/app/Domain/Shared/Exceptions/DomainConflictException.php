<?php

namespace App\Domain\Shared\Exceptions;

use RuntimeException;

final class DomainConflictException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
        int $status = 409,
    ) {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return (int) $this->getCode();
    }
}
