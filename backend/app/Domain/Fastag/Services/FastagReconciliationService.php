<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FastagTransaction;
use App\Domain\Accounting\Services\AccountingPeriodService;
use App\Domain\Accounting\Services\FastagAccountService;
use App\Domain\Fastag\Enums\FastagReconciliationStatus;
use App\Domain\Fastag\Enums\FastagTxnGranularity;
use App\Domain\Fastag\Models\FastagReconciliationAllocation;
use App\Domain\Fastag\Models\FastagReconciliationLink;
use App\Domain\Fastag\Models\FastagStagedTransaction;
use App\Domain\Fastag\Reconciliation\FastagReconciliationContract;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Individual + aggregate reconciliation. Auto financial posting disabled by default.
 */
final class FastagReconciliationService
{
    public function __construct(
        private readonly AccountingPeriodService $periods,
        private readonly FastagAccountService $fastagAccounts,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function contract(): array
    {
        return FastagReconciliationContract::rules();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function list(int $companyId, array $filters = []): array
    {
        $q = FastagStagedTransaction::query()
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit(200);
        if (! empty($filters['statement_import_id'])) {
            $q->where('statement_import_id', (int) $filters['statement_import_id']);
        }
        if (! empty($filters['reconciliation_status'])) {
            $q->where('reconciliation_status', $filters['reconciliation_status']);
        }
        if (! empty($filters['fastag_account_id'])) {
            $q->where('fastag_account_id', (int) $filters['fastag_account_id']);
        }

        return $q->with('allocation')->get()->map(fn (FastagStagedTransaction $s) => $this->stagedPayload($s))->all();
    }

    /**
     * Suggest match for a single staged toll against individual manual entries.
     * Equal amount alone is insufficient.
     */
    public function suggestIndividual(int $companyId, int $stagedId): FastagReconciliationLink
    {
        return DB::transaction(function () use ($companyId, $stagedId) {
            $staged = FastagStagedTransaction::query()
                ->where('company_id', $companyId)
                ->whereKey($stagedId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($staged->journal_created) {
                throw new AccountingException('Staged transaction already posted.', 'fastag_recon_already_posted', 422);
            }

            $this->assertOpenToll($staged);
            // A new suggestion replaces an earlier one that was never approved.
            FastagReconciliationLink::query()
                ->where('company_id', $companyId)
                ->where('staged_transaction_id', $staged->id)
                ->where('approval_status', '!=', 'approved')
                ->update(['approval_status' => 'rejected']);
            $taken = FastagReconciliationLink::query()
                ->where('company_id', $companyId)
                ->where('link_type', 'individual')
                ->whereIn('approval_status', ['pending', 'approved'])
                ->whereNotNull('manual_fastag_transaction_id')
                ->pluck('manual_fastag_transaction_id');

            $candidates = FastagTransaction::query()
                ->whereNotIn('id', $taken)
                ->where('company_id', $companyId)
                ->where('transaction_type', 'toll')
                ->where('granularity', FastagTxnGranularity::IndividualTransaction->value)
                ->when($staged->fastag_account_id, fn ($q) => $q->where('fastag_account_id', $staged->fastag_account_id))
                ->where('amount', $staged->amount)
                ->limit(20)
                ->get();

            $best = null;
            $method = null;
            foreach ($candidates as $manual) {
                $score = 0;
                $evidence = [];
                if ($staged->external_transaction_id
                    && $manual->external_transaction_id
                    && $manual->external_transaction_id === $staged->external_transaction_id) {
                    $score += 100;
                    $evidence[] = 'external_id';
                }
                if ($staged->matched_vehicle_id && (int) $manual->vehicle_id === (int) $staged->matched_vehicle_id) {
                    $score += 40;
                    $evidence[] = 'vehicle';
                }
                if ($staged->transaction_at && $manual->transaction_at) {
                    $diff = abs($staged->transaction_at->diffInMinutes($manual->transaction_at));
                    if ($diff <= 24 * 60) {
                        $score += 20;
                        $evidence[] = 'timestamp_window';
                    }
                }
                if ($staged->plaza_name && $manual->plaza_name && mb_strtolower((string) $manual->plaza_name) === mb_strtolower((string) $staged->plaza_name)) {
                    $score += 15;
                    $evidence[] = 'plaza';
                }
                // Amount-only is never enough.
                if ($score < 40) {
                    continue;
                }
                if ($best === null || $score > $best['score']) {
                    $best = ['manual' => $manual, 'score' => $score, 'evidence' => $evidence];
                    $method = 'individual_scored';
                }
            }

            if ($best === null) {
                $staged->update(['reconciliation_status' => FastagReconciliationStatus::Unmatched->value]);
                $link = FastagReconciliationLink::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'company_id' => $companyId,
                    'staged_transaction_id' => $staged->id,
                    'fastag_account_id' => $staged->fastag_account_id,
                    'link_type' => 'individual',
                    'match_status' => FastagReconciliationStatus::Unmatched->value,
                    'match_method' => 'no_sufficient_evidence',
                    'manual_amount' => null,
                    'staged_total' => $staged->amount,
                    'difference_amount' => null,
                    'expense_already_recognized' => false,
                    'evidence' => ['note' => 'Equal amount alone is insufficient.'],
                    'approval_status' => 'none',
                ]);

                return $link;
            }

            /** @var FastagTransaction $manual */
            $manual = $best['manual'];
            $staged->update(['reconciliation_status' => FastagReconciliationStatus::MatchSuggested->value]);

            return FastagReconciliationLink::query()->create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'staged_transaction_id' => $staged->id,
                'manual_fastag_transaction_id' => $manual->id,
                'fastag_account_id' => $staged->fastag_account_id ?? $manual->fastag_account_id,
                'provider_external_transaction_id' => $staged->external_transaction_id,
                'link_type' => 'individual',
                'match_status' => FastagReconciliationStatus::MatchSuggested->value,
                'match_method' => $method,
                'manual_amount' => $manual->amount,
                'staged_total' => $staged->amount,
                'difference_amount' => '0.00',
                'expense_already_recognized' => $manual->journal_entry_id !== null,
                'evidence' => ['score' => $best['score'], 'signals' => $best['evidence']],
                'approval_status' => 'pending',
            ]);
        });
    }

    /**
     * Many-to-one: allocate staged tolls against a trip/daily aggregate manual entry.
     *
     * @param  list<int>  $stagedIds
     */
    public function allocateToAggregate(
        int $companyId,
        int $manualTransactionId,
        array $stagedIds,
        User $actor,
    ): FastagReconciliationLink {
        return DB::transaction(function () use ($companyId, $manualTransactionId, $stagedIds, $actor) {
            $manual = FastagTransaction::query()
                ->where('company_id', $companyId)
                ->whereKey($manualTransactionId)
                ->lockForUpdate()
                ->firstOrFail();

            $granularity = (string) ($manual->granularity ?? '');
            if (! in_array($granularity, [
                FastagTxnGranularity::TripAggregate->value,
                FastagTxnGranularity::DailyAggregate->value,
            ], true)) {
                throw new AccountingException('Target must be a trip/daily aggregate toll.', 'fastag_recon_not_aggregate', 422);
            }

            $stagedRows = FastagStagedTransaction::query()
                ->where('company_id', $companyId)
                ->whereIn('id', $stagedIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($stagedRows->count() !== count(array_unique($stagedIds))) {
                throw new AccountingException('One or more staged transactions not found.', 'fastag_recon_staged_missing', 422);
            }

            // What is already allocated to this entry counts against its amount.
            $total = '0.00';
            $earlier = '0.00';
            foreach (FastagReconciliationAllocation::query()->where('manual_fastag_transaction_id', $manual->id)->where('status', 'active')->get() as $allocated) {
                $earlier = Money::add($earlier, Money::normalize((string) $allocated->allocated_amount));
            }
            foreach ($stagedRows as $s) {
                if ($s->allocation()->exists()) {
                    throw new AccountingException(
                        'Staged transaction already allocated.',
                        'fastag_recon_duplicate_allocation',
                        422
                    );
                }
                if ($s->journal_created) {
                    throw new AccountingException('Staged transaction already posted.', 'fastag_recon_already_posted', 422);
                }
                if ($s->transaction_type !== 'toll') {
                    throw new AccountingException('Only toll staged rows can allocate to aggregates.', 'fastag_recon_type_invalid', 422);
                }
                // Consistency checks
                if ($manual->fastag_account_id && $s->fastag_account_id && (int) $s->fastag_account_id !== (int) $manual->fastag_account_id) {
                    throw new AccountingException('Account mismatch for aggregate allocation.', 'fastag_recon_account_mismatch', 422);
                }
                if ($manual->vehicle_id && $s->matched_vehicle_id && (int) $s->matched_vehicle_id !== (int) $manual->vehicle_id) {
                    throw new AccountingException('Vehicle mismatch for aggregate allocation.', 'fastag_recon_vehicle_mismatch', 422);
                }
                $total = Money::add($total, Money::normalize((string) $s->amount));
            }

            $manualAmount = Money::normalize((string) $manual->amount);
            $diff = Money::subtract(Money::subtract($manualAmount, $earlier), $total);
            $cmp = Money::compare(Money::add($earlier, $total), $manualAmount);

            if ($cmp > 0) {
                throw new AccountingException(
                    'Allocated staged total exceeds aggregate balance.',
                    'fastag_recon_allocation_exceeds',
                    422
                );
            }

            // Exact match → matched; otherwise any remainder requires review (never auto-adjust journals).
            $status = Money::compare($diff, '0.00') === 0
                ? FastagReconciliationStatus::Matched->value
                : FastagReconciliationStatus::ReviewRequired->value;

            $link = FastagReconciliationLink::query()->create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'manual_fastag_transaction_id' => $manual->id,
                'fastag_account_id' => $manual->fastag_account_id,
                'link_type' => 'aggregate',
                'match_status' => $status,
                'match_method' => 'aggregate_many_to_one',
                'manual_amount' => $manualAmount,
                'staged_total' => $total,
                'difference_amount' => $diff,
                'expense_already_recognized' => $manual->journal_entry_id !== null,
                'evidence' => [
                    'staged_ids' => $stagedRows->pluck('id')->all(),
                    'example' => 'manual_1360_vs_parts',
                ],
                'approval_status' => Money::compare($diff, '0.00') === 0 ? 'pending' : 'pending',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ]);

            foreach ($stagedRows as $s) {
                FastagReconciliationAllocation::query()->create([
                    'company_id' => $companyId,
                    'reconciliation_link_id' => $link->id,
                    'staged_transaction_id' => $s->id,
                    'manual_fastag_transaction_id' => $manual->id,
                    'allocated_amount' => Money::normalize((string) $s->amount),
                    'currency' => $s->currency ?? 'INR',
                    'status' => 'active',
                    'evidence' => ['link_id' => $link->id],
                    'created_by' => $actor->id,
                ]);
                $s->update([
                    'reconciliation_status' => $status,
                ]);
            }

            $this->audit->log('fastag.recon.aggregate_allocated', $actor, $companyId, $link, [
                'manual_amount' => $manualAmount,
                'staged_total' => $total,
                'difference' => $diff,
            ]);

            return $link->fresh();
        });
    }

    public function review(int $companyId, int $linkId, User $actor, string $decision, ?string $notes = null): FastagReconciliationLink
    {
        return DB::transaction(function () use ($companyId, $linkId, $actor, $decision, $notes) {
            $link = FastagReconciliationLink::query()
                ->where('company_id', $companyId)
                ->whereKey($linkId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($decision, ['confirm', 'reject', 'needs_review'], true)) {
                throw new AccountingException('Invalid review decision.', 'fastag_recon_review_invalid', 422);
            }

            if ($link->approval_status === 'approved') {
                throw new AccountingException('An approved match cannot be changed.', 'fastag_recon_already_approved', 422);
            }
            if ($link->approval_status === 'rejected') {
                throw new AccountingException('This match was rejected.', 'fastag_recon_rejected', 422);
            }

            $status = match ($decision) {
                'confirm' => FastagReconciliationStatus::Matched->value,
                'reject' => FastagReconciliationStatus::Unmatched->value,
                default => FastagReconciliationStatus::ReviewRequired->value,
            };

            $link->update([
                'match_status' => $status,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'approval_status' => $decision === 'confirm' ? 'pending' : ($decision === 'reject' ? 'rejected' : 'pending'),
                'evidence' => array_merge($link->evidence ?? [], ['review_notes' => $notes]),
            ]);

            // Rejecting frees the statement rows to be matched again. Nothing was posted for them.
            $ids = FastagReconciliationAllocation::query()->where('reconciliation_link_id', $link->id)->pluck('staged_transaction_id')
                ->push($link->staged_transaction_id)->filter()->all();
            if ($decision === 'reject') {
                FastagReconciliationAllocation::query()->where('reconciliation_link_id', $link->id)->delete();
            }
            FastagStagedTransaction::query()->where('company_id', $companyId)->whereIn('id', $ids)
                ->update(['reconciliation_status' => $decision === 'confirm' ? FastagReconciliationStatus::MatchSuggested->value : $status]);

            return $link->fresh();
        });
    }

    /**
     * Approve a matched link. If expense already recognized: link only, no new journal.
     * If unrecognized and auto_post requested: post once via FastagAccountService.
     *
     * @param  array<string, mixed>  $options
     */
    public function approve(int $companyId, int $linkId, User $actor, array $options = []): FastagReconciliationLink
    {
        return DB::transaction(function () use ($companyId, $linkId, $actor, $options) {
            $link = FastagReconciliationLink::query()
                ->where('company_id', $companyId)
                ->whereKey($linkId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($link->approval_status === 'approved') {
                return $link;
            }

            if ($link->approval_status === 'rejected') {
                throw new AccountingException('This match was rejected.', 'fastag_recon_rejected', 422);
            }

            if (! in_array($link->match_status, [
                FastagReconciliationStatus::Matched->value,
                FastagReconciliationStatus::MatchSuggested->value,
            ], true) && Money::compare((string) ($link->difference_amount ?? '0'), '0.00') !== 0) {
                throw new AccountingException(
                    'Differences require controlled adjustment — not auto-approved.',
                    'fastag_recon_difference_pending',
                    422
                );
            }

            if ($link->expense_already_recognized || $link->link_type === 'aggregate') {
                // Link evidence only — never create another expense for recognized aggregates.
                $link->update([
                    'approval_status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'match_status' => FastagReconciliationStatus::Matched->value,
                    'journal_created_on_approve' => false,
                ]);
                if ($link->staged_transaction_id) {
                    FastagStagedTransaction::query()->whereKey($link->staged_transaction_id)->update([
                        'reconciliation_status' => FastagReconciliationStatus::Matched->value,
                    ]);
                }
                foreach (FastagReconciliationAllocation::query()->where('reconciliation_link_id', $link->id)->get() as $alloc) {
                    FastagStagedTransaction::query()->whereKey($alloc->staged_transaction_id)->update([
                        'reconciliation_status' => FastagReconciliationStatus::Matched->value,
                    ]);
                }

                $this->audit->log('fastag.recon.approved_link_only', $actor, $companyId, $link, [
                    'journals_created' => 0,
                ]);

                return $link->fresh();
            }

            $autoPost = (bool) ($options['create_journal'] ?? false);
            if (! $autoPost) {
                $link->update([
                    'approval_status' => 'approved',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'journal_created_on_approve' => false,
                ]);

                return $link->fresh();
            }

            // Explicit approved posting path for previously unrecognized individual toll.
            $staged = FastagStagedTransaction::query()
                ->where('company_id', $companyId)
                ->whereKey($link->staged_transaction_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($staged->journal_created) {
                throw new AccountingException('Duplicate journal blocked.', 'fastag_recon_duplicate_journal', 422);
            }
            $this->assertOpenToll($staged);

            $accountId = (int) ($staged->fastag_account_id ?? $link->fastag_account_id);
            if ($accountId <= 0) {
                throw new AccountingException('FASTag account required to post.', 'fastag_recon_account_required', 422);
            }

            $date = $this->asDateString($staged->accounting_date)
                ?? $this->asDateString($staged->transaction_at)
                ?? BusinessDate::today();
            $this->periods->assertWritableForDate($companyId, $date);

            $txn = $this->fastagAccounts->postToll($companyId, $accountId, [
                'amount' => Money::normalize((string) $staged->amount),
                'transaction_date' => $date,
                'accounting_date' => $date,
                'vehicle_id' => $staged->matched_vehicle_id,
                'trip_id' => $staged->suggested_trip_id,
                'plaza_name' => $staged->plaza_name,
                'external_transaction_id' => $staged->external_transaction_id,
                'client_uuid' => $staged->uuid,
                'notes' => 'Posted from approved reconciliation of staged provider/statement transaction.',
            ], $actor);

            $staged->update([
                'journal_created' => true,
                'posted_fastag_transaction_id' => $txn->id,
                'reconciliation_status' => FastagReconciliationStatus::Matched->value,
            ]);

            $link->update([
                'approval_status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'match_status' => FastagReconciliationStatus::Matched->value,
                'manual_fastag_transaction_id' => $txn->id,
                'journal_created_on_approve' => true,
                'expense_already_recognized' => true,
            ]);

            $this->audit->log('fastag.recon.approved_posted', $actor, $companyId, $link, [
                'fastag_transaction_id' => $txn->id,
            ]);

            return $link->fresh();
        });
    }

    /** Only an actual toll deduction that is not already accounted for may be matched or posted. */
    private function assertOpenToll(FastagStagedTransaction $staged): void
    {
        if ($staged->transaction_type !== 'toll') {
            throw new AccountingException('Only toll rows are matched or posted as expense.', 'fastag_recon_type_invalid', 422);
        }
        $approved = FastagReconciliationLink::query()->where('staged_transaction_id', $staged->id)->where('approval_status', 'approved')->exists();
        if ($approved || $staged->allocation()->exists()) {
            throw new AccountingException('This row is already reconciled.', 'fastag_recon_already_reconciled', 422);
        }
    }

    public function showLink(int $companyId, int $linkId): FastagReconciliationLink
    {
        return FastagReconciliationLink::query()
            ->where('company_id', $companyId)
            ->whereKey($linkId)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function stagedPayload(FastagStagedTransaction $s): array
    {
        return [
            'id' => $s->id,
            'uuid' => $s->uuid,
            'channel' => $s->channel,
            'transaction_type' => $s->transaction_type,
            'amount' => Money::toApiString((string) $s->amount),
            'currency' => $s->currency,
            'external_transaction_id' => $s->external_transaction_id,
            'reconciliation_status' => $s->reconciliation_status,
            'journal_created' => $s->journal_created,
            'vehicle_match_status' => $s->vehicle_match_status,
            'matched_vehicle_id' => $s->matched_vehicle_id,
            'suggested_trip_id' => $s->suggested_trip_id,
            'transaction_at' => $this->asIso($s->transaction_at),
            'plaza_name' => $s->plaza_name,
            'fastag_account_id' => $s->fastag_account_id,
            'statement_import_id' => $s->statement_import_id,
            'source_row' => $s->source_row,
            'link' => $this->openLink($s),
        ];
    }

    /** @return array<string, mixed>|null the match awaiting or holding approval */
    private function openLink(FastagStagedTransaction $s): ?array
    {
        $allocated = $s->allocation?->getAttribute('reconciliation_link_id');
        $link = FastagReconciliationLink::query()
            ->where('company_id', $s->company_id)
            ->where(fn ($q) => $q->where('staged_transaction_id', $s->id)->when($allocated, fn ($w) => $w->orWhere('id', $allocated)))
            ->where('approval_status', '!=', 'rejected')
            ->orderByDesc('id')
            ->first();

        return $link === null ? null : [
            'id' => $link->id,
            'link_type' => $link->link_type,
            'match_status' => $link->match_status,
            'approval_status' => $link->approval_status,
            'manual_amount' => $link->manual_amount !== null ? Money::toApiString((string) $link->manual_amount) : null,
            'staged_total' => $link->staged_total !== null ? Money::toApiString((string) $link->staged_total) : null,
            'difference_amount' => $link->difference_amount !== null ? Money::toApiString((string) $link->difference_amount) : null,
        ];
    }

    private function asDateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return substr((string) $value, 0, 10);
    }

    private function asIso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }

        return (string) $value;
    }
}
