<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Enums\FastagTransactionType;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Accounting\Models\FastagTransaction;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Fastag\Enums\FastagFundingSource;
use App\Domain\Fastag\Enums\FastagTxnGranularity;
use App\Domain\Fastag\Enums\FastagTxnSource;
use App\Domain\Fastag\Enums\FastagWalletScope;
use App\Domain\Fastag\Models\FastagProvider;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Domain\Trips\Models\TripExpense;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FastagAccountService
{
    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
        private readonly PostingIntent $intents,
    ) {}

    /**
     * Manual account creation — provider connection is optional.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAccount(array $data, User $actor): FastagAccount
    {
        $walletScope = FastagWalletScope::from((string) ($data['wallet_scope'] ?? (
            empty($data['vehicle_id']) ? FastagWalletScope::Shared->value : FastagWalletScope::Individual->value
        )));

        if ($walletScope === FastagWalletScope::Individual && empty($data['vehicle_id'])) {
            throw new AccountingException(
                'Individual wallet requires a vehicle_id (or use shared wallet_scope).',
                'fastag_vehicle_required',
                422,
            );
        }

        $openingKnown = array_key_exists('opening_balance_known', $data)
            ? (bool) $data['opening_balance_known']
            : array_key_exists('opening_balance', $data);

        $opening = null;
        if ($openingKnown) {
            if (! array_key_exists('opening_balance', $data) || $data['opening_balance'] === null || $data['opening_balance'] === '') {
                throw new AccountingException(
                    'opening_balance required when opening_balance_known is true.',
                    'fastag_opening_required',
                    422,
                );
            }
            $opening = Money::normalize((string) $data['opening_balance']);
        }

        $providerId = $data['fastag_provider_id'] ?? null;
        $providerName = (string) ($data['provider_name'] ?? 'Manual');
        if (! empty($data['provider_code'])) {
            $catalog = FastagProvider::query()->where('code', $data['provider_code'])->first();
            if ($catalog !== null) {
                $providerId = $catalog->id;
                $providerName = $catalog->name;
            }
        }

        return FastagAccount::query()->create([
            'company_id' => $data['company_id'],
            'uuid' => (string) Str::uuid(),
            'vehicle_id' => $walletScope === FastagWalletScope::Shared ? ($data['vehicle_id'] ?? null) : $data['vehicle_id'],
            'fastag_connection_id' => $data['fastag_connection_id'] ?? null,
            'fastag_provider_id' => $providerId,
            'provider_name' => $providerName,
            'custom_provider_name' => $data['custom_provider_name'] ?? null,
            'masked_tag_id' => $data['masked_tag_id'] ?? null,
            'provider_account_ref' => $data['provider_account_ref'] ?? null,
            'name' => $data['name'],
            'wallet_scope' => $walletScope->value,
            'status' => 'active',
            'opening_balance' => $opening ?? '0.00',
            'opening_balance_known' => $openingKnown,
            'opening_balance_date' => $data['opening_balance_date'] ?? null,
            'opening_posted' => false,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    /**
     * Name, provider, tag and open or closed. Money, opening balance, vehicle history and transactions never change here.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAccount(int $companyId, int $accountId, array $data, User $actor): FastagAccount
    {
        return DB::transaction(function () use ($companyId, $accountId, $data, $actor) {
            $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
            $account->fill(array_intersect_key($data, array_flip(['name', 'provider_name', 'masked_tag_id', 'status'])));
            $account->updated_by = $actor->id;
            $account->save();
            $this->auditLogger->log('fastag.account_updated', $actor, $companyId, $account, ['changes' => array_keys($account->getChanges())]);

            return $account;
        });
    }

    public function assertOpen(FastagAccount $account): void
    {
        if ($account->status === 'closed') {
            throw new AccountingException('This FASTag wallet is closed.', 'fastag_account_closed', 422);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function postRecharge(int $companyId, int $accountId, array $data, User $actor): FastagTransaction
    {
        return DB::transaction(function () use ($companyId, $accountId, $data, $actor) {
            $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
            $amount = Money::normalize((string) $data['amount']);
            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($data['payment_account_id'])
                ->firstOrFail();

            $clientUuid = (string) $data['client_uuid'];
            $intent = PostingIntent::hash([
                (int) $actor->id,
                $account->id,
                $paymentAccount->id,
                $amount,
                (string) $data['transaction_date'],
                (string) ($data['accounting_date'] ?? $data['transaction_date']),
                $data['vehicle_id'] ?? null,
                $data['external_transaction_id'] ?? null,
                $data['payment_reference'] ?? null,
                $data['notes'] ?? null,
            ]);
            if ($this->intents->posted($companyId, 'fastag_transaction', $clientUuid, 'recharge', $intent)) {
                return FastagTransaction::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->firstOrFail();
            }

            $this->assertOpen($account);
            $this->assertExternalIdUnique($companyId, $data['external_transaction_id'] ?? null, $account->fastag_connection_id);
            $this->assertClientUuidUnique($companyId, $clientUuid);

            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) ($data['accounting_date'] ?? $data['transaction_date']),
                'source_type' => 'fastag_transaction',
                'source_id' => $clientUuid,
                'payload_hash' => $intent,
                'operation_key' => $clientUuid,
                'purpose' => 'recharge',
                'description' => 'FASTag recharge',
                'lines' => [
                    [
                        'account_code' => '1300',
                        'debit' => $amount,
                        'credit' => null,
                        'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => null,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                    ],
                ],
            ], $actor);

            $txn = $this->createTxnRow($companyId, $account, $actor, [
                'client_uuid' => $clientUuid,
                'external_transaction_id' => $data['external_transaction_id'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'transaction_type' => FastagTransactionType::Recharge,
                'transaction_date' => $data['transaction_date'],
                'accounting_date' => $data['accounting_date'] ?? $data['transaction_date'],
                'transaction_at' => $data['transaction_at'] ?? null,
                'amount' => $amount,
                'payment_account_id' => $paymentAccount->id,
                'funding_source' => FastagFundingSource::PaymentAccount->value,
                'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                'source' => $data['source'] ?? FastagTxnSource::Manual->value,
                'granularity' => FastagTxnGranularity::IndividualTransaction->value,
                'evidence_path' => $data['evidence_path'] ?? null,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->auditLogger->log('fastag.recharge', $actor, $companyId, $txn);

            return $txn;
        });
    }

    /**
     * Individual wallet toll deduction (Dr Toll / Cr Prepaid).
     *
     * @param  array<string, mixed>  $data
     */
    public function postToll(int $companyId, int $accountId, array $data, User $actor): FastagTransaction
    {
        return $this->postTollLike($companyId, $accountId, $data, $actor, FastagTxnGranularity::IndividualTransaction);
    }

    /**
     * Trip/daily aggregate toll. Does not deduct wallet unless funding_source=wallet.
     *
     * @param  array<string, mixed>  $data
     */
    public function postAggregateToll(int $companyId, ?int $accountId, array $data, User $actor): FastagTransaction
    {
        $granularity = FastagTxnGranularity::from((string) $data['granularity']);
        if (! in_array($granularity, [FastagTxnGranularity::TripAggregate, FastagTxnGranularity::DailyAggregate], true)) {
            throw new AccountingException('Invalid aggregate granularity.', 'fastag_granularity_invalid', 422);
        }

        if ($granularity === FastagTxnGranularity::TripAggregate && empty($data['trip_id'])) {
            throw new AccountingException('trip_id required for trip_aggregate.', 'fastag_trip_required', 422);
        }
        if ($granularity === FastagTxnGranularity::DailyAggregate && empty($data['vehicle_id'])) {
            throw new AccountingException('vehicle_id required for daily_aggregate.', 'fastag_vehicle_required', 422);
        }

        // Plaza details optional for aggregates.
        $funding = FastagFundingSource::from((string) ($data['funding_source'] ?? FastagFundingSource::PaymentAccount->value));

        if ($funding === FastagFundingSource::Wallet) {
            if ($accountId === null) {
                throw new AccountingException(
                    'fastag_account_id required when funding_source is wallet.',
                    'fastag_account_required',
                    422,
                );
            }

            return $this->postTollLike($companyId, $accountId, $data, $actor, $granularity);
        }

        return $this->postNonWalletTollExpense($companyId, $accountId, $data, $actor, $granularity, $funding);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function postRefund(int $companyId, int $accountId, array $data, User $actor): FastagTransaction
    {
        return DB::transaction(function () use ($companyId, $accountId, $data, $actor) {
            $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
            $this->assertOpen($account);
            $amount = Money::normalize((string) $data['amount']);
            $kind = (string) ($data['refund_of'] ?? 'toll'); // toll|recharge

            $this->assertExternalIdUnique($companyId, $data['external_transaction_id'] ?? null, $account->fastag_connection_id);
            $this->assertClientUuidUnique($companyId, $data['client_uuid'] ?? null);

            if ($kind === 'recharge') {
                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['payment_account_id'])
                    ->firstOrFail();
                $lines = [
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                    ],
                    [
                        'account_code' => '1300',
                        'credit' => $amount,
                        'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                    ],
                ];
                $paymentAccountId = $paymentAccount->id;
            } else {
                // Toll refund: restore prepaid, reverse expense.
                $lines = [
                    [
                        'account_code' => '1300',
                        'debit' => $amount,
                        'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                    [
                        'account_code' => '5030',
                        'credit' => $amount,
                        'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                ];
                $paymentAccountId = null;
            }

            $sourceId = (string) ($data['client_uuid'] ?? 'fastag_refund_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) ($data['accounting_date'] ?? $data['transaction_date']),
                'source_type' => 'fastag_transaction',
                'source_id' => $sourceId,
                'purpose' => 'refund_'.$kind,
                'description' => 'FASTag refund ('.$kind.')',
                'lines' => $lines,
            ], $actor);

            $txn = $this->createTxnRow($companyId, $account, $actor, [
                'client_uuid' => $data['client_uuid'] ?? null,
                'external_transaction_id' => $data['external_transaction_id'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'transaction_type' => FastagTransactionType::Refund,
                'transaction_date' => $data['transaction_date'],
                'accounting_date' => $data['accounting_date'] ?? $data['transaction_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccountId,
                'trip_id' => $data['trip_id'] ?? null,
                'vehicle_id' => $data['vehicle_id'] ?? $account->vehicle_id,
                'source' => FastagTxnSource::Manual->value,
                'granularity' => FastagTxnGranularity::IndividualTransaction->value,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'meta' => ['refund_of' => $kind],
            ]);

            $this->auditLogger->log('fastag.refund', $actor, $companyId, $txn);

            return $txn;
        });
    }

    /**
     * @return array{
     *   account: FastagAccount,
     *   calculated_balance: string,
     *   opening_balance_known: bool,
     *   opening_balance: string|null,
     *   provider_verified_balance: string|null,
     *   provider_verified_balance_at: string|null,
     *   balance: string,
     *   transactions: list<array<string, mixed>>,
     *   notes: array<string, mixed>
     * }
     */
    public function statement(int $companyId, int $accountId): array
    {
        $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->firstOrFail();
        $known = (bool) $account->opening_balance_known;
        $balance = $known ? Money::normalize((string) ($account->opening_balance ?? '0.00')) : '0.00';
        $rows = [];
        foreach (
            FastagTransaction::query()
                ->where('fastag_account_id', $account->id)
                ->where('status', DocumentStatus::Posted->value)
                ->orderBy('transaction_date')
                ->orderBy('id')
                ->get() as $txn
        ) {
            $funding = (string) ($txn->funding_source ?? FastagFundingSource::Wallet->value);
            $affectsWallet = match ($txn->transaction_type) {
                FastagTransactionType::Recharge,
                FastagTransactionType::Refund,
                FastagTransactionType::Opening,
                FastagTransactionType::Adjustment => true,
                FastagTransactionType::Toll => $funding === FastagFundingSource::Wallet->value,
            };

            $amt = Money::toApiString($txn->amount);
            $signed = match ($txn->transaction_type) {
                FastagTransactionType::Recharge, FastagTransactionType::Opening => $amt,
                // A refunded recharge goes back to the bank; a refunded toll comes back to the wallet.
                FastagTransactionType::Refund => ($txn->meta['refund_of'] ?? 'toll') === 'recharge' ? Money::subtract('0.00', $amt) : $amt,
                FastagTransactionType::Toll => Money::subtract('0.00', $amt),
                FastagTransactionType::Adjustment => $amt,
            };

            if ($affectsWallet) {
                $balance = Money::add($balance, $signed);
            }

            $rows[] = [
                'id' => $txn->id,
                'type' => $txn->transaction_type->value,
                'source' => $txn->source ?? FastagTxnSource::Manual->value,
                'granularity' => $txn->granularity ?? FastagTxnGranularity::IndividualTransaction->value,
                'funding_source' => $txn->funding_source,
                'date' => $txn->transaction_date?->toDateString(),
                'accounting_date' => $txn->accounting_date?->toDateString() ?? $txn->transaction_date?->toDateString(),
                'amount' => $amt,
                'signed_amount' => $affectsWallet ? $signed : '0.00',
                'affects_wallet_balance' => $affectsWallet,
                'vehicle_id' => $txn->vehicle_id,
                'trip_id' => $txn->trip_id,
                'journal_entry_id' => $txn->journal_entry_id,
                'running_balance' => $balance,
                'external_transaction_id' => $txn->external_transaction_id,
            ];
        }

        return [
            'account' => $account,
            'calculated_balance' => $balance,
            'opening_balance_known' => $known,
            'opening_balance' => $known ? Money::toApiString((string) $account->opening_balance) : null,
            'provider_verified_balance' => $account->provider_verified_balance !== null
                ? Money::toApiString((string) $account->provider_verified_balance)
                : null,
            'provider_verified_balance_at' => $account->provider_verified_balance_at?->toIso8601String(),
            'balance' => $balance,
            'transactions' => $rows,
            'notes' => $known
                ? []
                : ['opening_balance_unknown' => true, 'calculated_balance_excludes_unknown_opening' => true],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function postTollLike(
        int $companyId,
        int $accountId,
        array $data,
        User $actor,
        FastagTxnGranularity $granularity,
    ): FastagTransaction {
        return DB::transaction(function () use ($companyId, $accountId, $data, $actor, $granularity) {
            $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
            $this->assertOpen($account);
            $amount = Money::normalize((string) $data['amount']);
            $vehicleId = $data['vehicle_id'] ?? $account->vehicle_id;

            if (! empty($data['trip_expense_id'])) {
                $expense = TripExpense::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['trip_expense_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($expense->journal_entry_id !== null || ($expense->posting_status ?? null) === 'posted') {
                    throw new AccountingException(
                        'Trip toll expense already posted; refusing duplicate FASTag toll recognition.',
                        'fastag_toll_duplicate',
                    );
                }
            }

            $this->assertExternalIdUnique($companyId, $data['external_transaction_id'] ?? null, $account->fastag_connection_id);
            $this->assertClientUuidUnique($companyId, $data['client_uuid'] ?? null);
            $this->assertDuplicateManualToll($account->id, $data, $amount, $granularity);

            $sourceId = (string) ($data['client_uuid'] ?? 'fastag_toll_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) ($data['accounting_date'] ?? $data['transaction_date']),
                'source_type' => 'fastag_transaction',
                'source_id' => $sourceId,
                'purpose' => 'toll',
                'description' => 'FASTag toll deduction ('.$granularity->value.')',
                'lines' => [
                    [
                        'account_code' => '5030',
                        'debit' => $amount,
                        'credit' => null,
                        'vehicle_id' => $vehicleId,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                    [
                        'account_code' => '1300',
                        'debit' => null,
                        'credit' => $amount,
                        'vehicle_id' => $vehicleId,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                ],
            ], $actor);

            $txn = $this->createTxnRow($companyId, $account, $actor, [
                'client_uuid' => $data['client_uuid'] ?? null,
                'external_transaction_id' => $data['external_transaction_id'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'transaction_type' => FastagTransactionType::Toll,
                'transaction_date' => $data['transaction_date'],
                'accounting_date' => $data['accounting_date'] ?? $data['transaction_date'],
                'transaction_at' => $data['transaction_at'] ?? null,
                'amount' => $amount,
                'trip_id' => $data['trip_id'] ?? null,
                'trip_expense_id' => $data['trip_expense_id'] ?? null,
                'vehicle_id' => $vehicleId,
                'funding_source' => FastagFundingSource::Wallet->value,
                'source' => $data['source'] ?? FastagTxnSource::Manual->value,
                'granularity' => $granularity->value,
                'plaza_id' => $data['plaza_id'] ?? null,
                'plaza_name' => $data['plaza_name'] ?? null,
                'evidence_path' => $data['evidence_path'] ?? null,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['trip_expense_id'])) {
                TripExpense::query()->whereKey($data['trip_expense_id'])->update([
                    'approval_status' => TripExpense::APPROVED,
                    'posting_status' => 'posted_via_fastag',
                    'journal_entry_id' => $journal->id,
                ]);
            }

            $this->auditLogger->log('fastag.toll', $actor, $companyId, $txn);

            return $txn;
        });
    }

    /**
     * Aggregate/expense toll funded outside FASTag wallet.
     *
     * @param  array<string, mixed>  $data
     */
    private function postNonWalletTollExpense(
        int $companyId,
        ?int $accountId,
        array $data,
        User $actor,
        FastagTxnGranularity $granularity,
        FastagFundingSource $funding,
    ): FastagTransaction {
        return DB::transaction(function () use ($companyId, $accountId, $data, $actor, $granularity, $funding) {
            $account = null;
            if ($accountId !== null) {
                $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($accountId)->lockForUpdate()->firstOrFail();
                $this->assertOpen($account);
            } else {
                // Ledger row still needs an account reference for statement history optional link —
                // create ephemeral? Spec says reuse ledger. Require account for manual aggregates linked to a company wallet book,
                // OR allow null account_id by using a company "manual toll book". Simplest: require account id in API always for aggregates
                // even when not deducting wallet — keeps one ledger. For payment-funded aggregate without wallet account,
                // OnlineTollPaymentService already exists. Here we still attach to a FASTag account for evidence linkage when provided.
                throw new AccountingException(
                    'fastag_account_id is required to record aggregate toll against the FASTag ledger (wallet not deducted unless funding_source=wallet).',
                    'fastag_account_required',
                    422,
                );
            }

            $amount = Money::normalize((string) $data['amount']);
            $vehicleId = $data['vehicle_id'] ?? $account->vehicle_id;
            if ($vehicleId !== null) {
                Vehicle::query()->where('company_id', $companyId)->whereKey($vehicleId)->firstOrFail();
            }

            $this->assertExternalIdUnique($companyId, $data['external_transaction_id'] ?? null, $account->fastag_connection_id);
            $this->assertClientUuidUnique($companyId, $data['client_uuid'] ?? null);
            $this->assertDuplicateManualToll($account->id, $data, $amount, $granularity);

            if ($funding === FastagFundingSource::Liability) {
                $lines = [
                    [
                        'account_code' => '5030',
                        'debit' => $amount,
                        'vehicle_id' => $vehicleId,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                    [
                        'account_code' => '2600',
                        'credit' => $amount,
                        'vehicle_id' => $vehicleId,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                ];
                $paymentAccountId = null;
            } else {
                $paymentAccount = PaymentAccount::query()
                    ->where('company_id', $companyId)
                    ->whereKey($data['payment_account_id'])
                    ->firstOrFail();
                $lines = [
                    [
                        'account_code' => '5030',
                        'debit' => $amount,
                        'vehicle_id' => $vehicleId,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $vehicleId,
                        'trip_id' => $data['trip_id'] ?? null,
                    ],
                ];
                $paymentAccountId = $paymentAccount->id;
            }

            $sourceId = (string) ($data['client_uuid'] ?? 'fastag_agg_'.Str::uuid());
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => (string) ($data['accounting_date'] ?? $data['transaction_date']),
                'source_type' => 'fastag_transaction',
                'source_id' => $sourceId,
                'purpose' => 'toll_aggregate_'.$granularity->value,
                'description' => 'FASTag aggregate toll ('.$granularity->value.', '.$funding->value.')',
                'lines' => $lines,
            ], $actor);

            $txn = $this->createTxnRow($companyId, $account, $actor, [
                'client_uuid' => $data['client_uuid'] ?? null,
                'external_transaction_id' => $data['external_transaction_id'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'transaction_type' => FastagTransactionType::Toll,
                'transaction_date' => $data['transaction_date'],
                'accounting_date' => $data['accounting_date'] ?? $data['transaction_date'],
                'amount' => $amount,
                'payment_account_id' => $paymentAccountId,
                'trip_id' => $data['trip_id'] ?? null,
                'trip_expense_id' => $data['trip_expense_id'] ?? null,
                'vehicle_id' => $vehicleId,
                'funding_source' => $funding->value,
                'source' => FastagTxnSource::Manual->value,
                'granularity' => $granularity->value,
                'plaza_id' => $data['plaza_id'] ?? null,
                'plaza_name' => $data['plaza_name'] ?? null,
                'evidence_path' => $data['evidence_path'] ?? null,
                'journal_entry_id' => $journal->id,
                'notes' => $data['notes'] ?? null,
                'meta' => ['wallet_deducted' => false],
            ]);

            $this->auditLogger->log('fastag.toll_aggregate', $actor, $companyId, $txn);

            return $txn;
        });
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function createTxnRow(int $companyId, FastagAccount $account, User $actor, array $attrs): FastagTransaction
    {
        return FastagTransaction::query()->create(array_merge([
            'company_id' => $companyId,
            'fastag_account_id' => $account->id,
            'fastag_connection_id' => $account->fastag_connection_id,
            'status' => DocumentStatus::Posted->value,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ], $attrs));
    }

    private function assertExternalIdUnique(int $companyId, ?string $externalId, ?int $connectionId): void
    {
        if ($externalId === null || $externalId === '') {
            return;
        }

        $q = FastagTransaction::query()
            ->where('company_id', $companyId)
            ->where('external_transaction_id', $externalId);
        if ($connectionId !== null) {
            $q->where('fastag_connection_id', $connectionId);
        }
        if ($q->exists()) {
            throw new AccountingException(
                'Duplicate external FASTag transaction id for connection scope.',
                'fastag_external_id_duplicate',
                422,
            );
        }
    }

    private function assertClientUuidUnique(int $companyId, ?string $clientUuid): void
    {
        if ($clientUuid === null || $clientUuid === '') {
            return;
        }
        if (FastagTransaction::query()->where('company_id', $companyId)->where('client_uuid', $clientUuid)->exists()) {
            throw new AccountingException(
                'Duplicate FASTag client_uuid financial source.',
                'fastag_client_uuid_duplicate',
                422,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertDuplicateManualToll(
        int $accountId,
        array $data,
        string $amount,
        FastagTxnGranularity $granularity,
    ): void {
        $q = FastagTransaction::query()
            ->where('fastag_account_id', $accountId)
            ->where('transaction_type', FastagTransactionType::Toll)
            ->where('amount', $amount)
            ->where('transaction_date', $data['transaction_date'])
            ->where('status', DocumentStatus::Posted->value)
            ->whereNotNull('journal_entry_id')
            ->where('granularity', $granularity->value);

        if (! empty($data['trip_id'])) {
            $q->where('trip_id', $data['trip_id']);
        }
        if (! empty($data['vehicle_id'])) {
            $q->where('vehicle_id', $data['vehicle_id']);
        }

        if ($q->exists() && (! empty($data['trip_id']) || $granularity === FastagTxnGranularity::DailyAggregate)) {
            throw new AccountingException('Duplicate FASTag toll for scope/date/amount.', 'fastag_toll_duplicate');
        }
    }
}
