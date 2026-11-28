<?php

namespace App\Domain\Platform\Exceptions;

use App\Domain\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

final class PlatformException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode, public readonly int $status)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return ApiResponse::error($this->errorCode, $this->getMessage(), $this->status);
    }
}
