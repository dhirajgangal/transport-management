<?php

namespace App\Console\Commands;

use App\Domain\SaaS\Enums\FeatureAvailability;
use App\Domain\SaaS\Models\SaasFeature;
use App\Domain\SaaS\Models\SaasPlan;
use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\SaaS\Services\PlanService;
use App\Domain\Tenancy\Enums\PlatformRole;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Creates the client-testing plans through PlanService (same path and audit as the Super Admin).
 * No prices, no payment. A plan that already exists is left unchanged.
 */
class SetupUatPlansCommand extends Command
{
    protected $signature = 'saas:setup-uat-plans';

    protected $description = 'Create the TRIAL (14 days) and UAT (90 days) plans with every operational feature, including offline sync';

    public function handle(FeatureCatalogService $catalog, PlanService $plans): int
    {
        if (app()->isProduction()) {
            $this->error('This is a testing setup command and does not run in production.');

            return self::FAILURE;
        }

        $actor = User::query()->where('platform_role', PlatformRole::SuperAdmin)->orderBy('id')->first();
        if ($actor === null) {
            $this->error('Create a Super Admin first: php artisan platform:create-admin');

            return self::FAILURE;
        }

        $catalog->seedDefaults();
        $features = SaasFeature::query()
            ->where('is_active', true)
            ->where('availability', '!=', FeatureAvailability::Planned->value)
            ->orderBy('sort_order')
            ->pluck('code')
            ->all();

        foreach ([['TRIAL', 'Free Trial', 14, 10], ['UAT', 'Client UAT', 90, 20]] as [$code, $name, $days, $order]) {
            if (SaasPlan::query()->where('code', $code)->exists()) {
                $this->line("Plan {$code} already exists; not changed.");

                continue;
            }

            $plans->createPlan([
                'code' => $code,
                'name' => $name,
                'sort_order' => $order,
                'version' => [
                    'trial_enabled' => true,
                    'trial_days' => $days,
                    'limit_vehicles' => 25,
                    'limit_drivers' => 25,
                    'limit_users' => 25,
                    'limit_storage_bytes' => 1024 * 1024 * 1024,
                    'feature_codes' => $features,
                ],
            ], $actor);

            $this->info("Created plan {$code}: {$days}-day trial, ".count($features).' features.');
        }

        return self::SUCCESS;
    }
}
