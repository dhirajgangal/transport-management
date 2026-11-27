<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\FreightReceivableService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Trips\Models\TripLoad;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Explicit load recognition only — automatic recognition remains blocked (DR-A05/A06).
 */
class FreightReceivableController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $accountingAccess,
        private readonly FreightReceivableService $freight,
    ) {}

    public function recognizeLoad(Request $request, int $tripLoad): JsonResponse
    {
        if (! $this->accountingAccess->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting manage required to recognize freight.', 403);
        }

        $data = $request->validate([
            'accounting_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
        ]);

        try {
            $receivable = $this->freight->recognizeLoad(
                TripLoad::query()->findOrFail($tripLoad),
                $request->user(),
                $data['accounting_date'] ?? null,
                $data['due_date'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['receivable' => $receivable], status: 201);
    }

    public function attemptAutomatic(Request $request, int $tripLoad): JsonResponse
    {
        try {
            $this->freight->attemptAutomaticRecognition(TripLoad::query()->findOrFail($tripLoad));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }
    }
}
