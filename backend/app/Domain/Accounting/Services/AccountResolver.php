<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\Account;

final class AccountResolver
{
    public function requireByCode(int $companyId, string $code): Account
    {
        $account = Account::query()
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->first();

        if ($account === null) {
            throw new AccountingException("Account code {$code} not found for company.", 'account_not_found', 404);
        }

        if (! $account->is_active || ! $account->is_postable) {
            throw new AccountingException("Account {$code} is not postable.", 'account_not_postable', 422);
        }

        return $account;
    }

    public function requirePostable(int $companyId, int $accountId): Account
    {
        $account = Account::query()
            ->where('company_id', $companyId)
            ->whereKey($accountId)
            ->first();

        if ($account === null) {
            throw new AccountingException('Account not found in active company.', 'account_not_found', 404);
        }

        if (! $account->is_active || ! $account->is_postable) {
            throw new AccountingException('Account is inactive or not postable.', 'account_not_postable', 422);
        }

        return $account;
    }
}
