<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\JournalEntryStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Accounting\Models\JournalEntryLine;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Models\TripLoad;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Central double-entry poster. Transaction boundary: source lock → validate → insert entry+lines → source row.
 */
final class JournalPoster
{
    public function __construct(
        private readonly AccountResolver $accounts,
        private readonly AccountingPeriodService $periods,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     company_id: int,
     *     accounting_date: string,
     *     source_type: string,
     *     source_id: string,
     *     purpose?: string,
     *     description?: string|null,
     *     operation_key?: string|null,
     *     payload_hash?: string|null,
     *     lines: list<array{
     *         account_id?: int,
     *         account_code?: string,
     *         debit?: string|null,
     *         credit?: string|null,
     *         description?: string|null,
     *         vehicle_id?: int|null,
     *         vehicle_group_id?: int|null,
     *         party_id?: int|null,
     *         fuel_pump_id?: int|null,
     *         driver_id?: int|null,
     *         partner_id?: int|null,
     *         trip_id?: int|null,
     *         trip_load_id?: int|null,
     *         payment_account_id?: int|null
     *     }>
     * }  $payload
     */
    public function post(array $payload, User $actor): JournalEntry
    {
        $companyId = (int) $payload['company_id'];
        $purpose = (string) ($payload['purpose'] ?? 'post');
        $sourceType = (string) $payload['source_type'];
        $sourceId = (string) $payload['source_id'];
        $payloadHash = $payload['payload_hash'] ?? $this->hashPayload($payload);

        return DB::transaction(function () use ($payload, $actor, $companyId, $purpose, $sourceType, $sourceId, $payloadHash) {
            $existing = FinancialSourcePosting::query()
                ->where('company_id', $companyId)
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->where('purpose', $purpose)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->status === FinancialSourcePosting::STATUS_CANCELLED) {
                    throw new AccountingException(
                        'This financial source was cancelled and cannot post.',
                        'source_posting_cancelled',
                        409,
                    );
                }
                if ($existing->payload_hash !== null && $existing->payload_hash !== $payloadHash) {
                    throw new AccountingException(
                        'Financial source already posted with a different payload.',
                        'source_posting_conflict',
                        409,
                    );
                }

                return JournalEntry::query()
                    ->with('lines')
                    ->findOrFail($existing->journal_entry_id);
            }

            $period = $this->periods->assertWritableForDate($companyId, (string) $payload['accounting_date']);
            $normalizedLines = $this->normalizeLines($companyId, $payload['lines'] ?? []);
            // An archived account takes no new money. Reversals of its old entries still post.
            if ($sourceType !== 'journal_reversal') {
                $this->assertPaymentAccountsOpen($companyId, $normalizedLines);
            }
            [$totalDebit, $totalCredit] = $this->assertBalanced($normalizedLines);

            $journalNumber = $this->nextJournalNumber($companyId);

            $entry = JournalEntry::query()->create([
                'company_id' => $companyId,
                'journal_number' => $journalNumber,
                'accounting_date' => $payload['accounting_date'],
                'posted_at' => now(),
                'accounting_period_id' => $period->id,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'purpose' => $purpose,
                'description' => $payload['description'] ?? null,
                'status' => JournalEntryStatus::Posted,
                'currency' => 'INR',
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
            ]);

            foreach ($normalizedLines as $index => $line) {
                JournalEntryLine::query()->create([
                    'company_id' => $companyId,
                    'journal_entry_id' => $entry->id,
                    'line_no' => $index + 1,
                    'account_id' => $line['account_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'currency' => 'INR',
                    'description' => $line['description'] ?? null,
                    'vehicle_id' => $line['vehicle_id'] ?? null,
                    'vehicle_group_id' => $line['vehicle_group_id'] ?? null,
                    'party_id' => $line['party_id'] ?? null,
                    'fuel_pump_id' => $line['fuel_pump_id'] ?? null,
                    'driver_id' => $line['driver_id'] ?? null,
                    'partner_id' => $line['partner_id'] ?? null,
                    'trip_id' => $line['trip_id'] ?? null,
                    'trip_load_id' => $line['trip_load_id'] ?? null,
                    'payment_account_id' => $line['payment_account_id'] ?? null,
                ]);
            }

            FinancialSourcePosting::query()->create([
                'company_id' => $companyId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'purpose' => $purpose,
                'operation_key' => $payload['operation_key'] ?? null,
                'journal_entry_id' => $entry->id,
                'status' => 'posted',
                'payload_hash' => $payloadHash,
            ]);

            $this->auditLogger->log('journal.posted', $actor, $companyId, $entry);

            return $entry->load('lines');
        });
    }

    /**
     * Design guard for multi-load freight: never allow simultaneous parent+load revenue sources.
     *
     * @param  list<string>  $sourceKeys  e.g. ["trip_freight:1", "trip_load_freight:10"]
     */
    public function assertFreightSourceExclusivity(array $sourceKeys): void
    {
        $hasParent = false;
        $hasLoad = false;
        foreach ($sourceKeys as $key) {
            if (str_starts_with($key, 'trip_freight:')) {
                $hasParent = true;
            }
            if (str_starts_with($key, 'trip_load_freight:')) {
                $hasLoad = true;
            }
        }

        if ($hasParent && $hasLoad) {
            throw new AccountingException(
                'Cannot recognize both parent trip freight and individual load freight as revenue.',
                'freight_source_double_count',
                422,
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function normalizeLines(int $companyId, array $lines): array
    {
        if (count($lines) < 2) {
            throw new AccountingException('A journal requires at least two lines.', 'journal_too_few_lines', 422);
        }

        $normalized = [];
        foreach ($lines as $line) {
            $account = isset($line['account_id'])
                ? $this->accounts->requirePostable($companyId, (int) $line['account_id'])
                : $this->accounts->requireByCode($companyId, (string) ($line['account_code'] ?? ''));

            $debitRaw = $line['debit'] ?? null;
            $creditRaw = $line['credit'] ?? null;
            $debit = ($debitRaw === null || $debitRaw === '') ? '0.00' : Money::normalize((string) $debitRaw);
            $credit = ($creditRaw === null || $creditRaw === '') ? '0.00' : Money::normalize((string) $creditRaw);

            $hasDebit = Money::isPositive($debit);
            $hasCredit = Money::isPositive($credit);

            if ($hasDebit && $hasCredit) {
                throw new AccountingException('A line cannot have both debit and credit.', 'line_debit_and_credit', 422);
            }
            if (! $hasDebit && ! $hasCredit) {
                throw new AccountingException('A line must have a positive debit or credit.', 'line_zero_amount', 422);
            }
            if (Money::compare($debit, '0.00') < 0 || Money::compare($credit, '0.00') < 0) {
                throw new AccountingException('Debit and credit amounts must not be negative.', 'line_negative_amount', 422);
            }

            $this->assertDimensionCompany($companyId, $line);

            $normalized[] = [
                'account_id' => $account->id,
                'debit' => $hasDebit ? $debit : '0.00',
                'credit' => $hasCredit ? $credit : '0.00',
                'description' => $line['description'] ?? null,
                'vehicle_id' => $line['vehicle_id'] ?? null,
                'vehicle_group_id' => $line['vehicle_group_id'] ?? null,
                'party_id' => $line['party_id'] ?? null,
                'fuel_pump_id' => $line['fuel_pump_id'] ?? null,
                'driver_id' => $line['driver_id'] ?? null,
                'partner_id' => $line['partner_id'] ?? null,
                'trip_id' => $line['trip_id'] ?? null,
                'trip_load_id' => $line['trip_load_id'] ?? null,
                'payment_account_id' => $line['payment_account_id'] ?? null,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{0: string, 1: string}
     */
    private function assertBalanced(array $lines): array
    {
        $debit = '0.00';
        $credit = '0.00';
        foreach ($lines as $line) {
            $debit = Money::add($debit, $line['debit']);
            $credit = Money::add($credit, $line['credit']);
        }

        if (Money::isZero($debit) && Money::isZero($credit)) {
            throw new AccountingException('Zero-value journals are not allowed.', 'journal_zero_total', 422);
        }

        if (Money::compare($debit, $credit) !== 0) {
            throw new AccountingException(
                "Journal is unbalanced: debit {$debit} != credit {$credit}.",
                'journal_unbalanced',
                422,
            );
        }

        return [$debit, $credit];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertPaymentAccountsOpen(int $companyId, array $lines): void
    {
        $ids = array_filter(array_column($lines, 'payment_account_id'));
        if ($ids !== [] && PaymentAccount::query()->where('company_id', $companyId)->whereIn('id', $ids)->where('status', 'archived')->exists()) {
            throw new AccountingException('This payment account is archived.', 'payment_account_archived', 422);
        }
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function assertDimensionCompany(int $companyId, array $line): void
    {
        $checks = [
            'vehicle_id' => [Vehicle::class, 'vehicles'],
            'vehicle_group_id' => [VehicleGroup::class, 'vehicle_groups'],
            'party_id' => [Party::class, 'parties'],
            'fuel_pump_id' => [FuelPump::class, 'fuel_pumps'],
            'driver_id' => [Driver::class, 'drivers'],
            'partner_id' => [Partner::class, 'partners'],
            'trip_id' => [Trip::class, 'trips'],
            'trip_load_id' => [TripLoad::class, 'trip_loads'],
            'payment_account_id' => [PaymentAccount::class, 'payment_accounts'],
        ];

        foreach ($checks as $field => [$model, $label]) {
            if (empty($line[$field])) {
                continue;
            }
            $exists = $model::query()
                ->where('company_id', $companyId)
                ->whereKey((int) $line[$field])
                ->exists();
            if (! $exists) {
                throw new AccountingException(
                    "Financial dimension {$label} does not belong to the company.",
                    'cross_company_dimension',
                    422,
                );
            }
        }
    }

    private function nextJournalNumber(int $companyId): string
    {
        $last = JournalEntry::query()
            ->where('company_id', $companyId)
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('journal_number');

        $seq = 1;
        if (is_string($last) && preg_match('/JE-(\d+)$/', $last, $matches) === 1) {
            $seq = ((int) $matches[1]) + 1;
        }

        return 'JE-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hashPayload(array $payload): string
    {
        $copy = $payload;
        unset($copy['operation_key'], $copy['payload_hash']);

        return hash('sha256', json_encode($copy, JSON_THROW_ON_ERROR));
    }
}
