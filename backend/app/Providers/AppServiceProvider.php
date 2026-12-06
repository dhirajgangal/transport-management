<?php

namespace App\Providers;

use App\Domain\Platform\Services\PlatformSettingsService;
use App\Domain\SaaS\Payments\PaymentProviderContract;
use App\Domain\SaaS\Payments\TestPaymentProvider;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\CompanyMembership;
use App\Domain\Tenancy\Services\TenantContext;
use App\Models\PersonalAccessToken;
use App\Policies\CompanyMembershipPolicy;
use App\Policies\CompanyPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(PaymentProviderContract::class, TestPaymentProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Defence in depth: debug output (stack traces, file paths) is only allowed locally and in tests,
        // even if a staging or production .env is misconfigured with APP_DEBUG=true.
        if (! $this->app->environment(['local', 'testing'])) {
            config(['app.debug' => false]);
        }

        Model::shouldBeStrict(! $this->app->isProduction());

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(CompanyMembership::class, CompanyMembershipPolicy::class);

        // Guard against WAMP MySQL servers that still default to MyISAM.
        if (in_array(config('database.default'), ['mysql', 'mariadb'], true)) {
            DB::statement('SET SESSION default_storage_engine = InnoDB');
        }
        app(PlatformSettingsService::class)->apply();
    }
}
