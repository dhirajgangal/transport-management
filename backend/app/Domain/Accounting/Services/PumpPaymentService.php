<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\PaymentAllocation;
use App\Domain\Accounting\Models\PumpPayment;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PumpPaymentService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly JournalReversalService $reversals,
        private readonly AuditLogger $auditLogger,
        private readonly PostingIntent $intents,
    ) {}

    /**
     * @param  array{
     *     company_id: int,
     *     fuel_pump_id: int,
     *     payment_account_id: int,
     *     payment_date: string,
     *     amount: string,
     *     payment_method?: string|null,
     *     transaction_reference?: string|null,
     *     client_uuid: string,
     *     notes?: string|null,
     *     allocations?: list<array{payable_id: int, amount: string}>
     * }  $data
     */
    public function create(array $data, User $actor): PumpPayment
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Payment amount must be positive.', 'invalid_payment_amount', 422);
            }

            $clientUuid = (string) $data['client_uuid'];
            $intent = PostingIntent::hash([
                (int) $actor->id,
                (int) $data['fuel_pump_id'],
                (int) $data['payment_account_id'],
                (string) $data['payment_date'],
                $amount,
                null,
                $data['payment_method'] ?? null,
                $data['transaction_reference'] ?? null,
                $data['notes'] ?? null,
                array_map(fn (array $row): array => [(int) $row['payable_id'], Money::normalize((string) $row['amount'])], array_values($data['allocations'] ?? [])),
            ]);
            if ($this->intents->posted($companyId, 'pump_payment', $clientUuid, 'post', $intent)) {
                return PumpPayment::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->firstOrFail();
            }

            $pump = FuelPump::query()->where('company_id', $companyId)->whereKey($data['fuel_pump_id'])->firstOrFail();
            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $allocations = $data['allocations'] ?? [];
            $allocatedTotal = '0.00';
            foreach ($allocations as $row) {
                $allocatedTotal = Money::add($allocatedTotal, self::positive((string) $row['amount']));
            }
            if (Money::compare($allocatedTotal, $amount) === 1) {
                throw new AccountingException('Allocated amount exceeds payment amount.', 'allocation_exceeds_payment', 422);
            }
            $unallocated = Money::subtract($amount, $allocatedTotal);

            // Pump payment reduces payable — never posts diesel expense again.
            $lines = [
                [
                    'account_code' => '2000',
                    'debit' => $amount,
                    'fuel_pump_id' => $pump->id,
                    'description' => 'Pump payment',
                ],
                [
                    'account_id' => $paymentAccount->gl_account_id,
                    'credit' => $amount,
                    'payment_account_id' => $paymentAccount->id,
                    'fuel_pump_id' => $pump->id,
                    'description' => 'Pump payment',
                ],
            ];

            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['payment_date'],
                'source_type' => 'pump_payment',
                'source_id' => $clientUuid,
                'payload_hash' => $intent,
                'purpose' => 'post',
                'operation_key' => $clientUuid,
                'description' => 'Pump payment '.$pump->name,
                'lines' => $lines,
            ], $actor);

            $payment = PumpPayment::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $clientUuid,
                'fuel_pump_id' => $pump->id,
                'payment_account_id' => $paymentAccount->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'allocated_amount' => $allocatedTotal,
                'unallocated_amount' => $unallocated,
                'payment_kind' => Money::isPositive($unallocated) && ! Money::isPositive($allocatedTotal) ? 'advance' : 'settlement',
                'payment_method' => $data['payment_method'] ?? null,
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'status' => DocumentStatus::Posted,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach ($allocations as $row) {
                $this->allocateToPayable($payment, (int) $row['payable_id'], Money::normalize((string) $row['amount']), $actor);
            }

            $this->auditLogger->log('pump_payment.created', $actor, $companyId, $payment);

            return $payment->fresh();
        });
    }

    public function allocate(PumpPayment $payment, int $payableId, string $amount, string $clientUuid, User $actor): PumpPayment
    {
        return DB::transaction(function () use ($payment, $payableId, $amount, $clientUuid, $actor) {
            $locked = PumpPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $allocAmount = self::positive($amount);
            $companyId = (int) $locked->company_id;
            $intent = PostingIntent::hash([(int) $locked->id, $payableId, $allocAmount]);
            if ($this->intents->posted($companyId, 'pump_payment_allocation', $clientUuid, 'allocate', $intent)) {
                return $locked;
            }
            if ($locked->status === DocumentStatus::Reversed) {
                throw new AccountingException('Cannot allocate a reversed payment.', 'payment_reversed', 422);
            }

            if (Money::compare($allocAmount, Money::toApiString($locked->unallocated_amount)) === 1) {
                throw new AccountingException('Allocation exceeds unallocated payment amount.', 'allocation_exceeds_unallocated', 422);
            }

            $this->allocateToPayable($locked, $payableId, $allocAmount, $actor);

            $locked->allocated_amount = Money::add(Money::toApiString($locked->allocated_amount), $allocAmount);
            $locked->unallocated_amount = Money::subtract(Money::toApiString($locked->amount), Money::toApiString($locked->allocated_amount));
            $locked->updated_by = $actor->id;
            $locked->save();
            // The payment already debited the pump ledger, so an allocation posts no journal of its own.
            $this->intents->record($companyId, 'pump_payment_allocation', $clientUuid, 'allocate', $intent);

            return $locked->fresh();
        });
    }

    public function reverse(PumpPayment $payment, string $reason, User $actor): PumpPayment
    {
        return DB::transaction(function () use ($payment, $reason, $actor) {
            $locked = PumpPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === DocumentStatus::Reversed) {
                throw new AccountingException('Payment already reversed.', 'already_reversed', 422);
            }

            $allocations = PaymentAllocation::query()
                ->where('company_id', $locked->company_id)
                ->where('source_type', 'pump_payment')
                ->where('source_id', $locked->id)
                ->where('status', DocumentStatus::Active)
                ->lockForUpdate()
                ->get();

            foreach ($allocations as $allocation) {
                $payable = Payable::query()->whereKey($allocation->target_id)->lockForUpdate()->firstOrFail();
                $amt = Money::toApiString($allocation->amount);
                $payable->allocated_amount = Money::subtract(Money::toApiString($payable->allocated_amount), $amt);
                $payable->outstanding_amount = Money::add(Money::toApiString($payable->outstanding_amount), $amt);
                $payable->status = Money::isZero(Money::toApiString($payable->outstanding_amount)) ? 'settled' : (
                    Money::isPositive(Money::toApiString($payable->allocated_amount)) ? 'partial' : 'open'
                );
                $payable->updated_by = $actor->id;
                $payable->save();

                $allocation->status = DocumentStatus::Reversed;
                $allocation->updated_by = $actor->id;
                $allocation->save();
            }

            $journal = JournalEntry::query()->whereKey($locked->journal_entry_id)->firstOrFail();
            $reversal = $this->reversals->reverse($journal, $reason, $actor);

            $locked->status = DocumentStatus::Reversed;
            $locked->reversed_by_journal_entry_id = $reversal->id;
            $locked->reversal_reason = $reason;
            $locked->allocated_amount = '0.00';
            $locked->unallocated_amount = Money::toApiString($locked->amount);
            $locked->updated_by = $actor->id;
            $locked->save();

            $this->auditLogger->log('pump_payment.reversed', $actor, (int) $locked->company_id, $locked, [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    private function allocateToPayable(PumpPayment $payment, int $payableId, string $amount, User $actor): PaymentAllocation
    {
        $payable = Payable::query()
            ->where('company_id', $payment->company_id)
            ->whereKey($payableId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($payable->fuel_pump_id !== $payment->fuel_pump_id) {
            throw new AccountingException('Payable pump must match payment pump.', 'pump_mismatch', 422);
        }
        if (! $payable->affects_payable) {
            throw new AccountingException('Cash diesel purchases do not hold credit payable outstanding.', 'not_credit_payable', 422);
        }
        if (Money::compare($amount, Money::toApiString($payable->outstanding_amount)) === 1) {
            throw new AccountingException('Allocation exceeds payable outstanding.', 'allocation_exceeds_outstanding', 422);
        }

        $allocation = PaymentAllocation::query()->create([
            'company_id' => $payment->company_id,
            'source_type' => 'pump_payment',
            'source_id' => $payment->id,
            'target_type' => 'payable',
            'target_id' => $payable->id,
            'amount' => $amount,
            'status' => DocumentStatus::Active,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $payable->allocated_amount = Money::add(Money::toApiString($payable->allocated_amount), $amount);
        $payable->outstanding_amount = Money::subtract(Money::toApiString($payable->amount), Money::toApiString($payable->allocated_amount));
        $payable->status = Money::isZero(Money::toApiString($payable->outstanding_amount))
            ? 'settled'
            : (Money::isPositive(Money::toApiString($payable->allocated_amount)) ? 'partial' : 'open');
        $payable->updated_by = $actor->id;
        $payable->save();

        return $allocation;
    }

    private static function positive(string $amount): string
    {
        $normalized = Money::normalize($amount);
        if (! Money::isPositive($normalized)) {
            throw new AccountingException('Allocation amount must be positive.', 'invalid_allocation_amount', 422);
        }

        return $normalized;
    }
}
