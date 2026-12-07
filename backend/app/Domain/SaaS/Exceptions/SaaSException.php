<?php

namespace App\Domain\SaaS\Exceptions;

use App\Domain\Shared\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaaSException extends Exception
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    /** The same envelope wherever a refusal is thrown, including inside a service. */
    public function render(Request $request): ?JsonResponse
    {
        return $request->is('api/*')
            ? ApiResponse::error($this->errorCode, $this->getMessage(), $this->status, $this->details)
            : null;
    }
}
