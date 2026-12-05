<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\OnlineTollPaymentMode;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\OnlineTollPayment;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Models\TripExpense;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Online / direct toll payments distinct from FASTag wallet recharge/deduction.
 * Does not invent the client's exact banking/UPI mechanism — records mode + payment date only.
 */
final class OnlineTollPaymentService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function post(array $data, User $actor): OnlineTollPayment
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $mode = OnlineTollPaymentMode::from((string) $data['payment_mode']);
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Toll amount must be positive.', 'invalid_toll_amount');
            }

            Vehicle::query()->where('company_id', $companyId)->whereKey($data['vehicle_id'])->firstOrFail();

            $dupQuery = OnlineTollPayment::query()
                ->where('company_id', $companyId)
                ->where('vehicle_id', $data['vehicle_id'])
                ->where('payment_date', $data['payment_date'])
                ->where('amount', $amount)
                ->where('status', DocumentStatus::Posted->value)
                ->whereNotNull('journal_entry_id');
            if (! empty($data['external_reference'])) {
                $dupQuery->where('external_reference', $data['external_reference']);
            }
            if ($dupQuery->exists()) {
                throw new AccountingException('Duplicate online toll payment detected.', 'online_toll_duplicate');
            }

            if (! empty($data['trip_expense_id'])) {
                $expense = TripExpense::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['trip_expense_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($expense->journal_entry_id !== null || ($expense->posting_status ?? null) === 'posted') {
                    throw new AccountingException(
                        'Trip toll expense already posted; refusing duplicate recognition.',
                        'online_toll_duplicate',
                    );
                }
            }

            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            if ($mode === OnlineTollPaymentMode::LiabilitySettlement) {
                // Settle previously recognized toll payable — do not re-expense.
                $lines = [
                    [
                        'account_code' => '2600',
                        'debit' => $amount,
                        'vehicle_id' => $data['vehicle_id'],
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $data['vehicle_id'],
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                ];
            } else {
                $lines = [
                    [
                        'account_code' => '5030',
                        'debit' => $amount,
                        'vehicle_id' => $data['vehicle_id'],
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $data['vehicle_id'],
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                ];
            }

            $sourceId = (string) ($data['client_uuid'] ?? 'online_toll_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'online_toll_payment',
                'source_id' => $sourceId,
                'purpose' => $mode->value,
                'description' => 'Online toll '.$mode->value,
                'lines' => $lines,
            ], $actor);

            $row = OnlineTollPayment::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $data['client_uuid'] ?? null,
                'vehicle_id' => $data['vehicle_id'],
                'trip_id' => $data['trip_id'] ?? null,
                'trip_expense_id' => $data['trip_expense_id'] ?? null,
                'fastag_account_id' => $data['fastag_account_id'] ?? null,
                'payment_mode' => $mode,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccount->id,
                'status' => DocumentStatus::Posted->value,
                'journal_entry_id' => $journal->id,
                'external_reference' => $data['external_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            if (! empty($data['trip_expense_id'])) {
                TripExpense::query()->whereKey($data['trip_expense_id'])->update([
                    'approval_status' => TripExpense::APPROVED,
                    'posting_status' => 'posted_via_online_toll',
                    'journal_entry_id' => $journal->id,
                ]);
            }

            $this->auditLogger->log('online_toll.posted', $actor, $companyId, $row);

            return $row;
        });
    }
}
