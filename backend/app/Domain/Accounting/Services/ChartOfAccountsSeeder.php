<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\SystemAccountRegistry;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ChartOfAccountsSeeder
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Idempotent system COA seed for a company.
     *
     * @return array{created: int, existing: int}
     */
    public function seedForCompany(int $companyId, ?User $actor = null): array
    {
        return DB::transaction(function () use ($companyId, $actor) {
            $created = 0;
            $existing = 0;

            foreach (SystemAccountRegistry::definitions() as $definition) {
                $account = Account::withoutGlobalScopes()
                    ->where('company_id', $companyId)
                    ->where('code', $definition['code'])
                    ->lockForUpdate()
                    ->first();

                if ($account !== null) {
                    $existing++;

                    continue;
                }

                $account = Account::withoutGlobalScopes()->create([
                    'company_id' => $companyId,
                    'code' => $definition['code'],
                    'name' => $definition['name'],
                    'name_hi' => $definition['name_hi'],
                    'name_gu' => $definition['name_gu'],
                    'classification' => $definition['classification'],
                    'cash_kind' => SystemAccountRegistry::CASH_KINDS[$definition['code']] ?? null,
                    'normal_balance' => $definition['normal_balance'],
                    'is_system' => true,
                    'is_postable' => true,
                    'is_active' => true,
                    'created_by' => $actor?->id,
                    'updated_by' => $actor?->id,
                ]);

                $this->auditLogger->log('account.system_seeded', $actor, $companyId, $account);
                $created++;
            }

            return ['created' => $created, 'existing' => $existing];
        });
    }
}
