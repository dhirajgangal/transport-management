<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\ReceiptKind;
use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\PartyReceipt;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\PaymentAllocation;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

final class PartyReceiptService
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
     *     party_id: int,
     *     payment_account_id: int,
     *     receipt_date: string,
     *     amount: string,
     *     receipt_kind?: string,
     *     payment_method?: string|null,
     *     transaction_reference?: string|null,
     *     client_uuid: string,
     *     notes?: string|null,
     *     allocations?: list<array{receivable_id: int, amount: string}>
     * }  $data
     */
    public function create(array $data, User $actor): PartyReceipt
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $amount = Money::normalize((string) $data['amount']);
            if (! Money::isPositive($amount)) {
                throw new AccountingException('Receipt amount must be positive.', 'invalid_receipt_amount', 422);
            }

            $clientUuid = (string) $data['client_uuid'];
            $intent = PostingIntent::hash([
                (int) $actor->id,
                (int) $data['party_id'],
                (int) $data['payment_account_id'],
                (string) $data['receipt_date'],
                $amount,
                (string) ($data['receipt_kind'] ?? ReceiptKind::Settlement->value),
                $data['payment_method'] ?? null,
                $data['transaction_reference'] ?? null,
                $data['notes'] ?? null,
                array_map(fn (array $row): array => [(int) $row['receivable_id'], Money::normalize((string) $row['amount'])], array_values($data['allocations'] ?? [])),
            ]);
            if ($this->intents->posted($companyId, 'party_receipt', $clientUuid, 'post', $intent)) {
                return PartyReceipt::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->firstOrFail();
            }

            $party = Party::query()->where('company_id', $companyId)->whereKey($data['party_id'])->firstOrFail();
            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $kind = ReceiptKind::tryFrom((string) ($data['receipt_kind'] ?? ReceiptKind::Settlement->value))
                ?? ReceiptKind::Settlement;

            $allocations = $data['allocations'] ?? [];
            $allocatedTotal = '0.00';
            foreach ($allocations as $row) {
                $allocatedTotal = Money::add($allocatedTotal, self::positive((string) $row['amount']));
            }
            if (Money::compare($allocatedTotal, $amount) === 1) {
                throw new AccountingException('Allocated amount exceeds receipt amount.', 'allocation_exceeds_receipt', 422);
            }

            $unallocated = Money::subtract($amount, $allocatedTotal);
            if ($kind === ReceiptKind::Advance && Money::isPositive($allocatedTotal)) {
                // Advance may still allocate later; allowing immediate apply is reclassification path below.
            }

            $lines = [
                [
                    'account_id' => $paymentAccount->gl_account_id,
                    'debit' => $amount,
                    'payment_account_id' => $paymentAccount->id,
                    'party_id' => $party->id,
                    'description' => 'Party receipt',
                ],
            ];

            if (Money::isPositive($allocatedTotal)) {
                $lines[] = [
                    'account_code' => '1100',
                    'credit' => $allocatedTotal,
                    'party_id' => $party->id,
                    'description' => 'Apply to receivables',
                ];
            }
            if (Money::isPositive($unallocated)) {
                $lines[] = [
                    'account_code' => '2300',
                    'credit' => $unallocated,
                    'party_id' => $party->id,
                    'description' => 'Customer advance / unallocated credit',
                ];
            }

            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) $data['receipt_date'],
                'source_type' => 'party_receipt',
                'source_id' => $clientUuid,
                'payload_hash' => $intent,
                'purpose' => 'post',
                'operation_key' => $clientUuid,
                'description' => 'Party receipt '.$party->name,
                'lines' => $lines,
            ], $actor);

            $receipt = PartyReceipt::query()->create([
                'company_id' => $companyId,
                'client_uuid' => $clientUuid,
                'party_id' => $party->id,
                'payment_account_id' => $paymentAccount->id,
                'receipt_date' => $data['receipt_date'],
                'amount' => $amount,
                'allocated_amount' => $allocatedTotal,
                'unallocated_amount' => $unallocated,
                'receipt_kind' => Money::isPositive($unallocated) && ! Money::isPositive($allocatedTotal)
                    ? ReceiptKind::Advance
                    : $kind,
                'payment_method' => $data['payment_method'] ?? null,
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'status' => DocumentStatus::Posted,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            // Fix source_id to stable receipt id for idempotency on reverse path.
            // (Initial post used client_uuid/operation key.)

            foreach ($allocations as $row) {
                $this->allocateToReceivable($receipt, (int) $row['receivable_id'], Money::normalize((string) $row['amount']), $actor, alreadyJournaled: true);
            }

            $this->auditLogger->log('party_receipt.created', $actor, $companyId, $receipt);

            return $receipt->fresh();
        });
    }

    /**
     * Allocate unallocated receipt credit to a receivable (reclass advance → AR).
     */
    public function allocate(PartyReceipt $receipt, int $receivableId, string $amount, string $clientUuid, User $actor): PartyReceipt
    {
        return DB::transaction(function () use ($receipt, $receivableId, $amount, $clientUuid, $actor) {
            $locked = PartyReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $allocAmount = self::positive($amount);
            $intent = PostingIntent::hash([(int) $locked->id, $receivableId, $allocAmount]);
            if ($this->intents->posted((int) $locked->company_id, 'party_receipt_allocation', $clientUuid, 'allocate', $intent)) {
                return $locked;
            }
            if ($locked->status === DocumentStatus::Reversed) {
                throw new AccountingException('Cannot allocate a reversed receipt.', 'receipt_reversed', 422);
            }

            if (Money::compare($allocAmount, Money::toApiString($locked->unallocated_amount)) === 1) {
                throw new AccountingException('Allocation exceeds unallocated receipt amount.', 'allocation_exceeds_unallocated', 422);
            }

            $allocation = $this->allocateToReceivable($locked, $receivableId, $allocAmount, $actor, alreadyJournaled: false);

            $locked->allocated_amount = Money::add(Money::toApiString($locked->allocated_amount), $allocAmount);
            $locked->unallocated_amount = Money::subtract(Money::toApiString($locked->amount), Money::toApiString($locked->allocated_amount));
            $locked->updated_by = $actor->id;
            $locked->save();

            // Reclass journal: Dr Customer Advance / Cr AR
            $journal = $this->poster->post([
                'company_id' => (int) $locked->company_id,
                'accounting_date' => DateValue::toDateString($locked->receipt_date) ?? BusinessDate::today(),
                'source_type' => 'party_receipt_allocation',
                'source_id' => $clientUuid,
                'payload_hash' => $intent,
                'operation_key' => $clientUuid,
                'purpose' => 'allocate',
                'description' => 'Apply customer credit to receivable',
                'lines' => [
                    [
                        'account_code' => '2300',
                        'debit' => $allocAmount,
                        'party_id' => $locked->party_id,
                    ],
                    [
                        'account_code' => '1100',
                        'credit' => $allocAmount,
                        'party_id' => $locked->party_id,
                    ],
                ],
            ], $actor);
            $allocation->journal_entry_id = $journal->id;
            $allocation->save();

            $this->auditLogger->log('party_receipt.allocated', $actor, (int) $locked->company_id, $locked);

            return $locked->fresh();
        });
    }

    public function reverse(PartyReceipt $receipt, string $reason, User $actor): PartyReceipt
    {
        return DB::transaction(function () use ($receipt, $reason, $actor) {
            $locked = PartyReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === DocumentStatus::Reversed) {
                throw new AccountingException('Receipt already reversed.', 'already_reversed', 422);
            }
            if ($locked->journal_entry_id === null) {
                throw new AccountingException('Receipt has no journal to reverse.', 'missing_journal', 422);
            }

            $allocations = PaymentAllocation::query()
                ->where('company_id', $locked->company_id)
                ->where('source_type', 'party_receipt')
                ->where('source_id', $locked->id)
                ->where('status', DocumentStatus::Active)
                ->lockForUpdate()
                ->get();

            foreach ($allocations as $allocation) {
                $receivable = Receivable::query()->whereKey($allocation->target_id)->lockForUpdate()->firstOrFail();
                $amt = Money::toApiString($allocation->amount);
                $receivable->allocated_amount = Money::subtract(Money::toApiString($receivable->allocated_amount), $amt);
                $receivable->outstanding_amount = Money::add(Money::toApiString($receivable->outstanding_amount), $amt);
                $receivable->updated_by = $actor->id;
                $receivable->save();

                $allocation->status = DocumentStatus::Reversed;
                $allocation->updated_by = $actor->id;
                $allocation->save();
            }

            // Later allocations moved advance credit with their own journals; those are reversed too.
            // The id prefix finds allocation journals posted before they were linked to their row.
            $allocationJournals = JournalEntry::query()
                ->where('company_id', $locked->company_id)
                ->where(fn ($query) => $query
                    ->whereIn('id', $allocations->pluck('journal_entry_id')->filter()->all())
                    ->orWhere(fn ($legacy) => $legacy
                        ->where('source_type', 'party_receipt_allocation')
                        ->where('source_id', 'like', $locked->id.'-%')))
                ->get();
            foreach ($allocationJournals as $allocationJournal) {
                $this->reversals->reverse($allocationJournal, $reason, $actor);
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

            $this->auditLogger->log('party_receipt.reversed', $actor, (int) $locked->company_id, $locked, [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    private function allocateToReceivable(
        PartyReceipt $receipt,
        int $receivableId,
        string $amount,
        User $actor,
        bool $alreadyJournaled,
    ): PaymentAllocation {
        $receivable = Receivable::query()
            ->where('company_id', $receipt->company_id)
            ->whereKey($receivableId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($receivable->party_id !== $receipt->party_id) {
            throw new AccountingException('Receivable party must match receipt party.', 'party_mismatch', 422);
        }
        if ($receivable->recognition_status !== RecognitionStatus::Recognized) {
            throw new AccountingException('Only recognized receivables can be allocated.', 'receivable_not_recognized', 422);
        }
        if (Money::compare($amount, Money::toApiString($receivable->outstanding_amount)) === 1) {
            throw new AccountingException('Allocation exceeds receivable outstanding.', 'allocation_exceeds_outstanding', 422);
        }

        $allocation = PaymentAllocation::query()->create([
            'company_id' => $receipt->company_id,
            'source_type' => 'party_receipt',
            'source_id' => $receipt->id,
            'target_type' => 'receivable',
            'target_id' => $receivable->id,
            'amount' => $amount,
            'status' => DocumentStatus::Active,
            'notes' => $alreadyJournaled ? 'posted_with_receipt' : 'allocated_later',
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $receivable->allocated_amount = Money::add(Money::toApiString($receivable->allocated_amount), $amount);
        $receivable->outstanding_amount = Money::subtract(Money::toApiString($receivable->recognized_amount), Money::toApiString($receivable->allocated_amount));
        $receivable->updated_by = $actor->id;
        $receivable->save();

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
