<?php

namespace Tests\Feature\Fastag;

use App\Domain\SaaS\Services\FeatureCatalogService;
use App\Domain\Tenancy\Enums\TenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

class FastagImportSafetyTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_mapped_import_posts_each_toll_once_and_never_expenses_a_recharge(): void
    {
        app(FeatureCatalogService::class)->seedDefaults();
        $ctx = $this->seedOperationalFleet('FSAFE');
        $api = '/api/v1/accounting/fastag';
        $wallet = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/fastag-accounts', ['name' => 'W', 'vehicle_id' => $ctx['vehicle']->id])->assertCreated()->json('data.fastag_account.id');
        $journals = fn (): int => DB::table('journal_entries')->count();
        $upload = fn (string $csv) => $this->asOwnerMultipart($ctx, 'POST', "{$api}/statement-imports", ['fastag_account_id' => $wallet], ['file' => UploadedFile::fake()->createWithContent('s.csv', $csv)])->assertCreated()->json('data.statement_import.id');

        $csv = "When,Paid,Kind,Plaza\n2026-11-01 10:00,350.00,toll,A\n2026-11-02 10:00,1000.00,recharge,\n,5.00,toll,B\n";
        $id = $upload($csv);
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$id}/validate")->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$id}/preview", ['column_map' => ['transaction_at' => 'When', 'amount' => 'Paid', 'transaction_type' => 'Kind', 'plaza_name' => 'Plaza']])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$id}/validate", ['dry_run' => true])->assertOk()
            ->assertJsonPath('data.statement_import.status', 'validated')->assertJsonPath('data.statement_import.staged_count', 2)->assertJsonPath('data.statement_import.issue_count', 1);
        $this->assertDatabaseCount('fastag_staged_transactions', 0);
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$id}/validate")->assertOk()->assertJsonPath('data.statement_import.staged_count', 2);
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$id}/preview")->assertStatus(422);
        $this->assertSame(0, $journals());

        // The same rows in a different file are not staged again.
        $again = $upload($csv."2026-11-03 10:00,50.00,toll,C\n");
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$again}/preview", ['column_map' => ['transaction_at' => 'When', 'amount' => 'Paid', 'transaction_type' => 'Kind', 'plaza_name' => 'Plaza']])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "{$api}/statement-imports/{$again}/validate")->assertOk()->assertJsonPath('data.statement_import.staged_count', 1);

        $rows = collect($this->asOwnerJson($ctx, 'GET', "{$api}/reconciliation?statement_import_id={$id}")->assertOk()->json('data.staged_transactions'))->keyBy('transaction_type');
        $this->asOwnerJson($ctx, 'POST', "{$api}/reconciliation/suggest-individual/{$rows['recharge']['id']}")->assertStatus(422);
        $link = $this->asOwnerJson($ctx, 'POST', "{$api}/reconciliation/suggest-individual/{$rows['toll']['id']}")->assertCreated()->json('data.reconciliation.id');
        $this->asOwnerJson($ctx, 'POST', "{$api}/reconciliation/{$link}/approve", ['create_journal' => true])->assertOk();
        $this->asOwnerJson($ctx, 'POST', "{$api}/reconciliation/{$link}/approve", ['create_journal' => true])->assertOk();
        $this->assertSame(1, $journals());
        $this->asOwnerJson($ctx, 'POST', "{$api}/reconciliation/suggest-individual/{$rows['toll']['id']}")->assertStatus(422);
        $this->asOwnerJson($ctx, 'POST', "{$api}/reconciliation/{$link}/review", ['decision' => 'reject'])->assertStatus(422);

        $key = (string) Str::uuid();
        $toll = fn () => $this->withHeaders(['Idempotency-Key' => $key])->asOwnerJson($ctx, 'POST', "/api/v1/accounting/fastag-accounts/{$wallet}/toll-transactions", ['amount' => '80.00', 'transaction_date' => '2026-11-04']);
        $toll()->assertCreated();
        $toll()->assertCreated();
        $this->assertSame(2, $journals());

        $this->asOwnerJson($ctx, 'GET', "{$api}/vehicle-toll-report?from=2026-11-01&to=2026-11-30")->assertOk()
            ->assertJsonPath('data.vehicle_toll_report.net_toll_total', '430.00');
        $this->asDriverJson($ctx, 'GET', "{$api}/vehicle-toll-report")->assertForbidden();
    }

    private function asOwnerMultipart(array $ctx, string $method, string $uri, array $fields, array $files)
    {
        $this->actingAsMobile($ctx['owner'], $ctx['company'], TenantRole::Owner);

        return $this->withHeaders(['Accept' => 'application/json', 'X-Company-Id' => (string) $ctx['company']->id])
            ->call($method, $uri, $fields, [], $files);
    }
}
