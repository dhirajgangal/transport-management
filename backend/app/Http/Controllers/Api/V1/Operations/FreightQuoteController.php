<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\Money;
use App\Domain\Shared\Support\TypedNumber;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\FreightBasis;
use App\Domain\Trips\Services\FreightQuoteService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class FreightQuoteController extends Controller
{
    public function __construct(
        private readonly OperationalAccess $access,
        private readonly FreightQuoteService $quotes,
    ) {}

    public function quote(Request $request): JsonResponse
    {
        if (! $this->access->canManageTrips($request->user()) && ! $this->access->canReadCommercial($request->user())) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        $request->merge(TypedNumber::cleanFields($request->all(), TripLoadController::NUMBERS));

        $data = $request->validate([
            'freight_basis' => ['required', Rule::enum(FreightBasis::class)],
            'freight_amount' => ['nullable', 'string', 'regex:'.Money::INPUT_PATTERN],
            'quantity' => ['nullable', 'numeric', 'min:0'],
            'rate' => ['nullable', 'numeric', 'min:0'],
            'distance_km' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $quote = $this->quotes->quote($data);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::refused($e);
        }

        return ApiResponse::success(['quote' => $quote]);
    }
}
