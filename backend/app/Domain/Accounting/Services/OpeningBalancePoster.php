<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\JournalEntry;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;

/**
 * Controlled opening-balance posting foundation (ADR-017).
 * Does not auto-post customer master balances — caller must supply approved amounts.
 */
final class OpeningBalancePoster
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AccountResolver $accounts,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     company_id: int,
     *     accounting_date: string,
     *     source_type: string,
     *     source_id: string,
     *     account_code: string,
     *     amount: string,
     *     side: 'debit'|'credit',
     *     description?: string|null,
     *     party_id?: int|null,
     *     fuel_pump_id?: int|null,
     *     payment_account_id?: int|null
     * }  $input
     */
    public function preview(array $input): array
    {
        $amount = Money::normalize((string) $input['amount']);
        if (! Money::isPositive($amount)) {
            throw new AccountingException('Opening balance amount must be positive.', 'invalid_opening_amount', 422);
        }

        $side = $input['side'];
        if (! in_array($side, ['debit', 'credit'], true)) {
            throw new AccountingException('Opening balance side must be debit or credit.', 'invalid_opening_side', 422);
        }

        $primary = $this->accounts->requireByCode((int) $input['company_id'], (string) $input['account_code']);
        $offset = $this->accounts->requireByCode((int) $input['company_id'], '3000');

        return [
            'balanced' => true,
            'primary_account' => ['id' => $primary->id, 'code' => $primary->code],
            'offset_account' => ['id' => $offset->id, 'code' => $offset->code],
            'amount' => $amount,
            'side' => $side,
            'lines' => $this->buildLines($input, $primary->id, $offset->id, $amount, $side),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function post(array $input, User $actor): JournalEntry
    {
        $preview = $this->preview($input);

        $entry = $this->poster->post([
            'company_id' => (int) $input['company_id'],
            'accounting_date' => (string) $input['accounting_date'],
            'source_type' => (string) $input['source_type'],
            'source_id' => (string) $input['source_id'],
            'purpose' => 'opening_balance',
            'description' => $input['description'] ?? 'Opening balance posting',
            'lines' => $preview['lines'],
        ], $actor);

        $this->auditLogger->log('opening_balance.posted', $actor, (int) $input['company_id'], $entry, [
            'source_type' => $input['source_type'],
            'source_id' => $input['source_id'],
        ]);

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    private function buildLines(array $input, int $primaryId, int $offsetId, string $amount, string $side): array
    {
        $primaryLine = [
            'account_id' => $primaryId,
            'debit' => $side === 'debit' ? $amount : null,
            'credit' => $side === 'credit' ? $amount : null,
            'description' => $input['description'] ?? 'Opening balance',
            'party_id' => $input['party_id'] ?? null,
            'fuel_pump_id' => $input['fuel_pump_id'] ?? null,
            'payment_account_id' => $input['payment_account_id'] ?? null,
        ];

        $offsetLine = [
            'account_id' => $offsetId,
            'debit' => $side === 'credit' ? $amount : null,
            'credit' => $side === 'debit' ? $amount : null,
            'description' => 'Opening balance offset',
        ];

        return [$primaryLine, $offsetLine];
    }
}
