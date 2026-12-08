<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\JournalReversalService;
use App\Domain\Shared\Support\ApiResponse;
use App\Http\Controllers\Api\V1\Operations\Concerns\PaginatesOperations;
use App\Http\Controllers\Controller;
use App\Http\Resources\Accounting\JournalEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JournalEntryController extends Controller
{
    use PaginatesOperations;

    public function __construct(
        private readonly AccountingAccess $access,
        private readonly JournalReversalService $reversals,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting read requires accounting.read.', 403);
        }

        $query = JournalEntry::query()->with('lines')->orderByDesc('id');
        if ($request->filled('source_type')) {
            $query->where('source_type', $request->string('source_type'));
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));
        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'journal_entries' => JournalEntryResource::collection($paginator->items())->resolve(),
        ], meta: $this->paginationMeta($paginator));
    }

    public function show(Request $request, int $journalEntry): JsonResponse
    {
        if (! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting read requires accounting.read.', 403);
        }

        $model = JournalEntry::query()->with('lines')->findOrFail($journalEntry);

        return ApiResponse::success([
            'journal_entry' => (new JournalEntryResource($model))->resolve(),
        ]);
    }

    public function reverse(Request $request, int $journalEntry): JsonResponse
    {
        if (! $this->access->canReverse($request->user())) {
            return ApiResponse::error('forbidden', 'Accounting reverse permission required.', 403);
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'accounting_date' => ['nullable', 'date'],
        ]);

        $model = JournalEntry::query()->findOrFail($journalEntry);
        // A diesel posting carries a pump bill. Reversing only its journal would leave the bill behind.
        if (in_array($model->source_type, ['diesel_entry', 'diesel_entry_correction'], true)) {
            return ApiResponse::error('use_diesel_correction', 'Correct the diesel entry instead. Its pump bill is corrected with it.', 422);
        }

        try {
            $reversal = $this->reversals->reverse(
                $model,
                $data['reason'],
                $request->user(),
                $data['accounting_date'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success([
            'journal_entry' => (new JournalEntryResource($reversal))->resolve(),
            'original_journal_entry' => (new JournalEntryResource($model->fresh()->load('lines')))->resolve(),
        ], status: 201);
    }
}
