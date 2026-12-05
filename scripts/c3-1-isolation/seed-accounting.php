<?php

declare(strict_types=1);

/* Synthetic chart of accounts, payment account and a locked month on the seeded verify database. */

use App\Domain\Accounting\Services\ChartOfAccountsSeeder;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Services\TenantContext;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/guard.php';

$app = c31_app();
$app->make(Kernel::class)->bootstrap();
c31_require_verified($app);

$company = Company::query()->where('name', 'QA Road Lines')->firstOrFail();
$app->make(TenantContext::class)->set((int) $company->id);
$app->make(ChartOfAccountsSeeder::class)->seedForCompany((int) $company->id);
echo "chart seeded\n";
