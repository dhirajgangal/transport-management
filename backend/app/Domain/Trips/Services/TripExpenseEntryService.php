<?php

namespace App\Domain\Trips\Services;

use App\Domain\Fleet\Models\ExpenseCategory;
use App\Domain\Shared\Exceptions\DomainConflictException;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Enums\TripStatus;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripExpense;
use App\Domain\Trips\Models\TripLoad;
use App\Models\User;
use App\Policies\DriverEntryPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * The one place a trip expense is created, shared by the online API and offline sync.
 */
final class TripExpenseEntryService
{
    public function __construct(
        private readonly OperationalAccess $access,
        private readonly DriverEntryPolicy $policy,
        private readonly DriverAdvanceSettlementService $settlements,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public function create(array $data, User $actor): TripExpense
    {
        if (! $this->access->canManageExpenses($actor)) {
            throw new AuthorizationException;
        }
        $trip = Trip::query()->findOrFail($data['trip_id']);
        $isDriver = $this->access->isDriver($actor);
        if ($isDriver) {
            $this->policy->authorizeExpenseTrip($actor, $trip->id);
        }

        if ($trip->status === TripStatus::Cancelled) {
            $this->refuse('validation_error', 'Cannot add expense to cancelled trip.');
        }

        $category = ExpenseCategory::query()->findOrFail($data['expense_category_id']);
        if ($category->requires_custom_name && empty($data['expense_name'])) {
            $this->refuse('validation_error', 'expense_name is required for this category.');
        }
        if ($category->requires_description && empty($data['expense_description'])) {
            $this->refuse('validation_error', 'expense_description is required for this category.');
        }

        try {
            $amount = Money::normalize((string) $data['amount']);
        } catch (InvalidArgumentException $e) {
            $this->refuse('validation_error', $e->getMessage());
        }

        $tripLoadId = null;
        if (! empty($data['trip_load_id'])) {
            $tripLoadId = TripLoad::query()
                ->where('trip_id', $trip->id)
                ->whereKey((int) $data['trip_load_id'])
                ->firstOrFail()
                ->id;
        }

        if ($this->settlements->isPosted($trip->id)) {
            $this->refuse('settlement_posted', 'The advance settlement of this trip is already posted.');
        }

        // Repeated same-category expenses are allowed; only client_uuid / idempotency prevent duplicates.
        // Optional trip_load_id is traceability only — contribution still counts the amount once (ADR-034).
        $expense = TripExpense::query()->create([
            'company_id' => $trip->company_id,
            'client_uuid' => $data['client_uuid'] ?? null,
            'trip_id' => $trip->id,
            'trip_load_id' => $tripLoadId,
            'allocation_scope' => 'trip',
            'expense_category_id' => $category->id,
            'amount' => $amount,
            // A driver's own claim counts only after the office approves it.
            'approval_status' => $isDriver ? TripExpense::PENDING : TripExpense::APPROVED,
            'approved_by' => $isDriver ? null : $actor->id,
            'approved_at' => $isDriver ? null : now(),
            'expense_name' => $data['expense_name'] ?? null,
            'expense_description' => $data['expense_description'] ?? null,
            'expense_date' => $data['expense_date'],
            'notes' => $data['notes'] ?? null,
            'receipt_attachment_id' => $data['receipt_attachment_id'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log('trip_expense.created', $actor, $expense->company_id, $expense);

        return $expense;
    }

    private function refuse(string $code, string $message): never
    {
        throw new DomainConflictException($code, $message, [], 422);
    }
}
