<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\RecognitionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Payable;
use App\Domain\Accounting\Models\Receivable;
use App\Domain\Fuel\Models\FuelPump;
use App\Domain\Parties\Enums\OpeningBalanceType;
use App\Domain\Parties\Models\Party;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\Money;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Controlled opening-balance preview/post for masters (ADR-017). Never auto-posts all masters.
 */
final class MasterOpeningBalanceService
{
    public function __construct(private readonly OpeningBalancePoster $poster) {}

    /**
     * @return array<string, mixed>
     */
    public function previewParty(Party $party): array
    {
        $amount = Money::toApiString($party->opening_balance ?? '0');
        if (! Money::isPositive($amount)) {
            throw new AccountingException('Party opening balance is zero — nothing to post.', 'zero_opening_balance', 422);
        }

        $type = $party->opening_balance_type instanceof OpeningBalanceType
            ? $party->opening_balance_type
            : OpeningBalanceType::Receivable;

        return $this->poster->preview([
            'company_id' => (int) $party->company_id,
            'accounting_date' => DateValue::toDateString($party->opening_balance_date) ?? BusinessDate::today(),
            'source_type' => 'party_opening',
            'source_id' => (string) $party->id,
            'account_code' => $type === OpeningBalanceType::Payable ? '2300' : '1100',
            'amount' => $amount,
            'side' => $type === OpeningBalanceType::Payable ? 'credit' : 'debit',
            'party_id' => $party->id,
            'description' => 'Party opening balance',
        ]);
    }

    public function postParty(Party $party, User $actor, ?string $dueDate = null): mixed
    {
        return DB::transaction(function () use ($party, $actor, $dueDate) {
            $preview = $this->previewParty($party);
            $date = DateValue::toDateString($party->opening_balance_date) ?? BusinessDate::today();
            $type = $party->opening_balance_type instanceof OpeningBalanceType
                ? $party->opening_balance_type
                : OpeningBalanceType::Receivable;

            $entry = $this->poster->post([
                'company_id' => (int) $party->company_id,
                'accounting_date' => $date,
                'source_type' => 'party_opening',
                'source_id' => (string) $party->id,
                'account_code' => $preview['primary_account']['code'],
                'amount' => $preview['amount'],
                'side' => $preview['side'],
                'party_id' => $party->id,
                'description' => 'Party opening balance',
            ], $actor);

            if ($type === OpeningBalanceType::Receivable) {
                Receivable::query()->firstOrCreate(
                    [
                        'company_id' => $party->company_id,
                        'source_type' => 'party_opening',
                        'source_id' => (string) $party->id,
                    ],
                    [
                        'party_id' => $party->id,
                        'freight_amount' => $preview['amount'],
                        'recognized_amount' => $preview['amount'],
                        'allocated_amount' => '0.00',
                        'outstanding_amount' => $preview['amount'],
                        'accounting_date' => $date,
                        'due_date' => $dueDate,
                        'recognition_status' => RecognitionStatus::Recognized,
                        'journal_entry_id' => $entry->id,
                        'created_by' => $actor->id,
                        'updated_by' => $actor->id,
                    ],
                );
            }

            return $entry;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function previewPump(FuelPump $pump): array
    {
        $amount = Money::toApiString($pump->opening_payable_balance ?? '0');
        if (! Money::isPositive($amount)) {
            throw new AccountingException('Pump opening payable is zero — nothing to post.', 'zero_opening_balance', 422);
        }

        return $this->poster->preview([
            'company_id' => (int) $pump->company_id,
            'accounting_date' => DateValue::toDateString($pump->opening_balance_date) ?? BusinessDate::today(),
            'source_type' => 'pump_opening',
            'source_id' => (string) $pump->id,
            'account_code' => '2000',
            'amount' => $amount,
            'side' => 'credit',
            'fuel_pump_id' => $pump->id,
            'description' => 'Pump opening payable',
        ]);
    }

    public function postPump(FuelPump $pump, User $actor): mixed
    {
        return DB::transaction(function () use ($pump, $actor) {
            $preview = $this->previewPump($pump);
            $date = DateValue::toDateString($pump->opening_balance_date) ?? BusinessDate::today();

            $entry = $this->poster->post([
                'company_id' => (int) $pump->company_id,
                'accounting_date' => $date,
                'source_type' => 'pump_opening',
                'source_id' => (string) $pump->id,
                'account_code' => '2000',
                'amount' => $preview['amount'],
                'side' => 'credit',
                'fuel_pump_id' => $pump->id,
                'description' => 'Pump opening payable',
            ], $actor);

            Payable::query()->firstOrCreate(
                [
                    'company_id' => $pump->company_id,
                    'source_type' => 'pump_opening',
                    'source_id' => (string) $pump->id,
                ],
                [
                    'fuel_pump_id' => $pump->id,
                    'payable_type' => 'opening',
                    'payment_mode' => 'credit',
                    'affects_payable' => true,
                    'amount' => $preview['amount'],
                    'allocated_amount' => '0.00',
                    'outstanding_amount' => $preview['amount'],
                    'accounting_date' => $date,
                    'status' => 'open',
                    'journal_entry_id' => $entry->id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ],
            );

            return $entry;
        });
    }
}
