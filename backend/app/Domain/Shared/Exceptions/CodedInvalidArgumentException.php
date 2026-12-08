<?php

namespace App\Domain\Shared\Exceptions;

use InvalidArgumentException;

/** An input refusal that clients can name in the user's own language, and show under its field. */
final class CodedInvalidArgumentException extends InvalidArgumentException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
