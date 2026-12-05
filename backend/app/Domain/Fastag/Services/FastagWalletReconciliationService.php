<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Models\FastagTransaction;
use App\Domain\Fastag\Models\FastagStagedTransaction;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\Money;

/**
 * Account-level wallet reconciliation. Unknown openings stay unknown — never treated as zero.
 */
final class FastagWalletReconciliationService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function vehicleTolls(int $companyId, array $filters): array
    {
        $rows = FastagTransaction::query()
            ->where('company_id', $companyId)
            ->where('status', 'posted')
            ->whereIn('transaction_type', ['toll', 'refund'])
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('transaction_date', '<=', $d))
            ->when($filters['fastag_account_id'] ?? null, fn ($q, $id) => $q->where('fastag_account_id', (int) $id))
            ->get();

        $vehicles = [];
        $total = '0.00';
        foreach ($rows as $t) {
            $refund = $t->transaction_type->value === 'refund';
            // A refunded recharge is wallet money coming back, not a toll.
            if ($refund && ($t->meta['refund_of'] ?? 'toll') === 'recharge') {
                continue;
            }
            $id = (int) ($t->vehicle_id ?? 0);
            $vehicles[$id] ??= ['vehicle_id' => $id ?: null, 'tolls' => '0.00', 'refunds' => '0.00', 'net' => '0.00', 'count' => 0];
            $amount = Money::normalize((string) $t->amount);
            $field = $refund ? 'refunds' : 'tolls';
            $vehicles[$id][$field] = Money::add($vehicles[$id][$field], $amount);
            $vehicles[$id]['net'] = Money::subtract($vehicles[$id]['tolls'], $vehicles[$id]['refunds']);
            $vehicles[$id]['count'] += $refund ? 0 : 1;
            $total = $refund ? Money::subtract($total, $amount) : Money::add($total, $amount);
        }
        $names = Vehicle::query()->where('company_id', $companyId)->whereIn('id', array_keys($vehicles))->pluck('registration_number', 'id');
        foreach ($vehicles as $id => $row) {
            $vehicles[$id]['registration_number'] = $names[$id] ?? null;
        }

        return ['net_toll_total' => $total, 'vehicles' => array_values($vehicles)];
    }

    /**
     * @return array<string, mixed>
     */
    public function reconcile(int $companyId, int $accountId): array
    {
        $account = FastagAccount::query()
            ->where('company_id', $companyId)
            ->whereKey($accountId)
            ->firstOrFail();

        $txns = FastagTransaction::query()
            ->where('company_id', $companyId)
            ->where('fastag_account_id', $accountId)
            ->orderBy('id')
            ->get();

        $recharges = '0.00';
        $tolls = '0.00';
        $refunds = '0.00';
        $adjustments = '0.00';

        foreach ($txns as $t) {
            $amt = Money::normalize((string) $t->amount);
            $type = $t->transaction_type instanceof \BackedEnum
                ? $t->transaction_type->value
                : (string) $t->transaction_type;
            // Only wallet-funded tolls affect prepaid asset balance.
            if ($type === 'recharge' || $type === 'opening') {
                $recharges = Money::add($recharges, $amt);
            } elseif ($type === 'toll' && (string) ($t->funding_source ?? 'wallet') === 'wallet') {
                $tolls = Money::add($tolls, $amt);
            } elseif ($type === 'refund') {
                // A refunded recharge leaves the wallet for the bank.
                $refunds = ($t->meta['refund_of'] ?? 'toll') === 'recharge' ? Money::subtract($refunds, $amt) : Money::add($refunds, $amt);
            } elseif ($type === 'adjustment') {
                $adjustments = Money::add($adjustments, $amt);
            }
        }

        $openingKnown = (bool) $account->opening_balance_known;
        $opening = $openingKnown && $account->opening_balance !== null
            ? Money::normalize((string) $account->opening_balance)
            : null;

        $calculated = null;
        if ($opening !== null) {
            $calculated = Money::add($opening, $recharges);
            $calculated = Money::subtract($calculated, $tolls);
            $calculated = Money::add($calculated, $refunds);
            $calculated = Money::add($calculated, $adjustments);
        }

        $providerVerified = $account->provider_verified_balance !== null
            ? Money::normalize((string) $account->provider_verified_balance)
            : null;

        $difference = null;
        if ($calculated !== null && $providerVerified !== null) {
            $difference = Money::subtract($providerVerified, $calculated);
        }

        $unmatchedStaged = FastagStagedTransaction::query()
            ->where('company_id', $companyId)
            ->where('fastag_account_id', $accountId)
            ->where('journal_created', false)
            ->whereIn('reconciliation_status', ['unmatched', 'review_required', 'match_suggested', 'partially_matched'])
            ->count();

        return [
            'fastag_account_id' => $account->id,
            'wallet_scope' => $account->wallet_scope,
            'opening_balance_known' => $openingKnown,
            'opening_balance' => $opening,
            'recharges' => $recharges,
            'wallet_toll_deductions' => $tolls,
            'refunds' => $refunds,
            'adjustments' => $adjustments,
            'calculated_closing_balance' => $calculated,
            'provider_verified_balance' => $providerVerified,
            'provider_verified_balance_at' => $account->provider_verified_balance_at?->toIso8601String(),
            'reconciliation_difference' => $difference,
            'unknown_opening_not_treated_as_zero' => ! $openingKnown,
            'unmatched_staged_count' => $unmatchedStaged,
            'note' => 'Provider-verified balance is never manufactured from manual calculations. Shared wallets: account balance ≠ vehicle-wise toll expense.',
        ];
    }
}
