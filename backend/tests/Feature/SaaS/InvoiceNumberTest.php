<?php

namespace Tests\Feature\SaaS;

use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Services\BillingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\SaasTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Rows must be committed to be visible to the parallel workers, so this class cannot use RefreshDatabase.
 */
class InvoiceNumberTest extends TestCase
{
    use SaasTestHelpers;
    use TenantTestHelpers;

    private const WORKERS = 6;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('transportpro_testing', DB::connection()->getDatabaseName());
        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    protected function tearDown(): void
    {
        // Committed rows remain, so the next RefreshDatabase test has to migrate again.
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_invoices_issued_in_the_same_second_get_distinct_numbers(): void
    {
        [$subscription, $actor] = $this->paidSubscription();
        $this->travelTo(now()->startOfSecond());
        $base = 'SAAS-'.$subscription->company_id.'-'.now()->format('YmdHis').'-'.$subscription->id;
        $billing = app(BillingService::class);

        $first = $billing->issueInvoiceForSubscription($subscription, $actor);
        $stored = (array) DB::table('saas_invoices')->find($first->id);
        $second = $billing->issueInvoiceForSubscription($subscription, $actor);
        $third = $billing->issueInvoiceForSubscription($subscription, $actor);

        $this->assertSame(
            [$base, $base.'-2', $base.'-3'],
            [$first->invoice_number, $second->invoice_number, $third->invoice_number],
        );
        $this->assertSame($stored, (array) DB::table('saas_invoices')->find($first->id));
        $this->assertCount(1, $third->lines);
    }

    public function test_parallel_processes_never_share_a_number(): void
    {
        [$subscription, $actor] = $this->paidSubscription();
        $startFile = sys_get_temp_dir().'/invoice-start-'.Str::uuid();
        $input = json_encode([
            'subscription_id' => $subscription->id,
            'actor_id' => $actor->id,
            'now' => now()->startOfSecond()->toDateTimeString(),
            'start_file' => $startFile,
        ], JSON_THROW_ON_ERROR);

        $workers = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/invoice_worker.php')], base_path());
            $process->setInput($input);
            $process->setTimeout(60);
            $process->start();
            $workers[] = $process;
        }

        $numbers = [];
        try {
            foreach ($workers as $process) {
                $process->waitUntil(fn (): bool => str_contains($process->getOutput(), "ready\n"));
            }
            touch($startFile);
            foreach ($workers as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
                $lines = explode("\n", trim($process->getOutput()));
                $numbers[] = (string) end($lines);
            }
        } finally {
            if (file_exists($startFile)) {
                unlink($startFile);
            }
        }

        $this->assertCount(self::WORKERS, array_unique($numbers), implode(' | ', $numbers));
        $this->assertSame(self::WORKERS, SaasInvoice::withoutGlobalScopes()->where('saas_subscription_id', $subscription->id)->count());
    }

    /**
     * @return array{SaasSubscription, User}
     */
    private function paidSubscription(): array
    {
        $company = $this->createTenantWithRoles('INV')['company'];
        $admin = User::factory()->platformAdmin()->create();
        $plan = $this->seedSaasPlan($admin)['plan'];

        return [$this->seedPaidSubscription($company->id, $plan->id, $admin), $admin];
    }
}
