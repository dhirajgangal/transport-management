<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DocumentStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\PaymentAccount;
use App\Domain\Accounting\Models\VehicleFixedExpense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class VehicleFixedExpenseService
{
    /** @var array<string, string> */
    private const EXPENSE_CODES = [
        'insurance' => '5210',
        'road_tax' => '5900',
        'permit' => '5900',
        'maintenance' => '5200',
        'repairs' => '5200',
        'service' => '5200',
        'daily_other' => '5900',
        'other' => '5900',
    ];

    public function __construct(
        private readonly JournalPoster $poster,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Draft daily/vehicle expense entry (authorized staff / data operator). No journal.
     * Insurance/tax annual recognition policy remains pending — entry allowed; classification blocked for prepaid.
     *
     * @param  array<string, mixed>  $data
     */
    public function enter(array $data, User $actor): VehicleFixedExpense
    {
        $companyId = (int) $data['company_id'];
        $code = (string) $data['expense_code'];
        if (! isset(self::EXPENSE_CODES[$code])) {
            throw new AccountingException('Unsupported vehicle fixed expense code.', 'invalid_fixed_expense_code');
        }
        if (($data['classification'] ?? 'operating_expense') !== 'operating_expense') {
            throw new AccountingException(
                'Non-operating classifications (prepaid/asset) require approved policy before posting.',
                'fixed_expense_classification_blocked',
            );
        }

        Vehicle::query()->where('company_id', $companyId)->whereKey($data['vehicle_id'])->firstOrFail();
        $amount = Money::normalize((string) $data['amount']);

        $row = VehicleFixedExpense::query()->create([
            'company_id' => $companyId,
            'client_uuid' => $data['client_uuid'] ?? null,
            'vehicle_id' => $data['vehicle_id'],
            'expense_category_id' => $data['expense_category_id'] ?? null,
            'expense_code' => $code,
            'expense_date' => $data['expense_date'],
            'payment_date' => $data['payment_date'] ?? $data['expense_date'],
            'amount' => $amount,
            'classification' => 'operating_expense',
            'payment_account_id' => $data['payment_account_id'] ?? null,
            'status' => 'draft',
            'entry_source' => $data['entry_source'] ?? 'staff',
            'submitted_by' => $actor->id,
            'notes' => $data['notes'] ?? null,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);

        $this->auditLogger->log('vehicle_fixed_expense.entered', $actor, $companyId, $row);

        return $row;
    }

    /**
     * Financial approval + journal posting (owner / accounting.post).
     *
     * @param  array<string, mixed>  $data  optional overrides at post time
     */
    public function approveAndPost(int $companyId, int $expenseId, User $actor, array $data = []): VehicleFixedExpense
    {
        return DB::transaction(function () use ($companyId, $expenseId, $actor, $data) {
            /** @var VehicleFixedExpense $row */
            $row = VehicleFixedExpense::query()
                ->where('company_id', $companyId)
                ->whereKey($expenseId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($row->journal_entry_id !== null || $row->status === DocumentStatus::Posted->value) {
                throw new AccountingException('Expense already posted.', 'fixed_expense_already_posted');
            }

            $paymentAccountId = (int) ($data['payment_account_id'] ?? $row->payment_account_id);
            if ($paymentAccountId <= 0) {
                throw new AccountingException('payment_account_id required to post expense.', 'payment_account_required');
            }
            $paymentAccount = PaymentAccount::query()
                ->where('company_id', $companyId)
                ->whereKey($paymentAccountId)
                ->firstOrFail();

            $amount = Money::toApiString($row->amount);
            $paymentDateAttr = $row->getAttribute('payment_date');
            $expenseDateAttr = $row->getAttribute('expense_date');
            $fallbackDate = $paymentDateAttr instanceof \DateTimeInterface
                ? $paymentDateAttr->format('Y-m-d')
                : (is_string($paymentDateAttr) && $paymentDateAttr !== ''
                    ? $paymentDateAttr
                    : ($expenseDateAttr instanceof \DateTimeInterface
                        ? $expenseDateAttr->format('Y-m-d')
                        : (string) $expenseDateAttr));
            $accountingDate = (string) ($data['payment_date'] ?? $fallbackDate);
            $sourceId = (string) ($row->client_uuid ?? 'vfix_'.$row->id);
            $journal = $this->poster->post([
                'company_id' => $companyId,
                'accounting_date' => $accountingDate,
                'source_type' => 'vehicle_fixed_expense',
                'source_id' => $sourceId,
                'purpose' => 'post',
                'description' => 'Vehicle fixed expense '.$row->expense_code,
                'lines' => [
                    [
                        'account_code' => self::EXPENSE_CODES[$row->expense_code] ?? '5900',
                        'debit' => $amount,
                        'vehicle_id' => $row->vehicle_id,
                    ],
                    [
                        'account_id' => $paymentAccount->gl_account_id,
                        'debit' => null,
                        'credit' => $amount,
                        'payment_account_id' => $paymentAccount->id,
                        'vehicle_id' => $row->vehicle_id,
                    ],
                ],
            ], $actor);

            $row->forceFill([
                'payment_account_id' => $paymentAccount->id,
                'payment_date' => $accountingDate,
                'status' => DocumentStatus::Posted->value,
                'journal_entry_id' => $journal->id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'updated_by' => $actor->id,
            ])->save();

            $this->auditLogger->log('vehicle_fixed_expense.posted', $actor, $companyId, $row);

            return $row->fresh();
        });
    }

    /**
     * Legacy one-shot post (owner). Creates draft then posts.
     *
     * @param  array<string, mixed>  $data
     */
    public function post(array $data, User $actor): VehicleFixedExpense
    {
        $draft = $this->enter([
            ...$data,
            'entry_source' => $data['entry_source'] ?? 'owner',
        ], $actor);

        return $this->approveAndPost((int) $data['company_id'], $draft->id, $actor, [
            'payment_account_id' => $data['payment_account_id'],
            'payment_date' => $data['payment_date'] ?? $data['expense_date'],
        ]);
    }
}
