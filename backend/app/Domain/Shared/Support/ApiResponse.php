<?php

namespace App\Domain\Shared\Support;

use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta
     */
    public static function success(array $data = [], array $meta = [], int $status = 200): JsonResponse
    {
        $payload = [
            'success' => true,
            'data' => $data,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /** A refused input: its own code when it has one, and the field it belongs under. */
    public static function refused(InvalidArgumentException $e): JsonResponse
    {
        $coded = $e instanceof CodedInvalidArgumentException ? $e : null;

        return self::error(
            $coded->errorCode ?? 'validation_error',
            $e->getMessage(),
            422,
            $coded?->field !== null ? [$coded->field => [$e->getMessage()]] : [],
        );
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $details = [],
    ): JsonResponse {
        $payload = [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];

        if ($details !== []) {
            $payload['error']['details'] = $details;
        }

        return response()->json($payload, $status);
    }
}
