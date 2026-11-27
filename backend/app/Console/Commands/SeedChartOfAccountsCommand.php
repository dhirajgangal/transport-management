<?php

namespace App\Console\Commands;

use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;

class SeedChartOfAccountsCommand extends Command
{
    protected $signature = 'accounting:seed-coa {--company= : Specific company id}';

    protected $description = 'Idempotently seed system chart of accounts for one or all companies';

    public function handle(ChartOfAccountsSeeder $seeder): int
    {
        $query = Company::query()->orderBy('id');
        if ($this->option('company') !== null) {
            $query->whereKey((int) $this->option('company'));
        }

        foreach ($query->cursor() as $company) {
            $result = $seeder->seedForCompany((int) $company->id);
            $this->info("Company {$company->id}: created={$result['created']} existing={$result['existing']}");
        }

        return self::SUCCESS;
    }
}
