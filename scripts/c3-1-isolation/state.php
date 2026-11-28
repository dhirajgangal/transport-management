<?php

declare(strict_types=1);

/* Read-only snapshot of the disposable database, used to prove refused writes changed nothing. */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/guard.php';

$app = c31_app();
$app->make(Kernel::class)->bootstrap();
$identity = c31_require_verified($app);

$rows = fn (string $table, array $columns) => DB::table($table)->orderBy('id')->get($columns)->map(fn ($row) => (array) $row)->all();

echo json_encode([
    'server' => ['port' => (int) $identity['port'], 'database' => $identity['db']],
    'companies' => $rows('companies', ['id', 'status', 'subscription_enforcement']),
    'plan_change_requests' => $rows('saas_plan_change_requests', ['id', 'company_id', 'status']),
    'subscriptions' => $rows('saas_subscriptions', ['id', 'company_id', 'saas_plan_version_id', 'status', 'trial_ends_at']),
    'applied_events' => $rows_applied = DB::table('saas_subscription_events')->where('event_type', 'plan_change.applied')->orderBy('id')->get(['company_id', 'saas_subscription_id'])->map(fn ($row) => (array) $row)->all(),
    'counts' => [
        'companies' => DB::table('companies')->count(),
        'plans' => DB::table('saas_plans')->count(),
        'plan_versions' => DB::table('saas_plan_versions')->count(),
        'subscription_events' => DB::table('saas_subscription_events')->count(),
        'invoices' => DB::table('saas_invoices')->count(),
        'payment_attempts' => DB::table('saas_payment_attempts')->count(),
    ],
]).PHP_EOL;
