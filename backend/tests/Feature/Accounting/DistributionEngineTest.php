<?php

namespace Tests\Feature\Accounting;

use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Services\RolePermissionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OperationsTestHelpers;
use Tests\Support\TenantTestHelpers;
use Tests\TestCase;

/**
 * Phase 4D — distribution schemes + BCMath engine (synthetic workbook golden fixtures).
 */
class DistributionEngineTest extends TestCase
{
    use OperationsTestHelpers;
    use RefreshDatabase;
    use TenantTestHelpers;

    public function test_sequential_remuneration_then_residual_matches_workbook_july_pattern(): void
    {
        $ctx = $this->seedOperationalFleet('4DJ');
        [$pRemun, $p10, $p20a, $p20b, $p50] = $this->makePartners($ctx, 5);

        $versionId = $this->createActivatedStagedScheme($ctx, [
            [
                'sort_order' => 1,
                'name' => 'Remuneration',
                'stage_key' => 'remuneration',
                'calculation_basis' => 'original_result',
                'allocation_method' => 'percentage',
                'line_type' => 'remuneration',
                'members' => [
                    ['partner_id' => $pRemun->id, 'sort_order' => 1, 'percentage' => '12'],
                ],
            ],
            [
                'sort_order' => 2,
                'name' => 'Residual',
                'stage_key' => 'residual',
                'calculation_basis' => 'remaining_result',
                'allocation_method' => 'percentage',
                'line_type' => 'residual',
                'members' => [
                    ['partner_id' => $p10->id, 'sort_order' => 1, 'percentage' => '10'],
                    ['partner_id' => $p20a->id, 'sort_order' => 2, 'percentage' => '20'],
                    ['partner_id' => $p20b->id, 'sort_order' => 3, 'percentage' => '20'],
                    ['partner_id' => $p50->id, 'sort_order' => 4, 'percentage' => '50'],
                ],
            ],
        ]);

        $run = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', [
            'distribution_scheme_version_id' => $versionId,
            'input_distributable_amount' => '9102.00',
            'period_label' => 'JULY-fixture',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.distribution_run');

        $this->assertSame('9102.00', $run['allocated_total_amount']);
        $this->assertSame('9102.00', $run['input_distributable_amount']);
        $this->assertSame('not_posted', $run['posting_status']);

        $byKey = collect($run['items'])->groupBy('stage_key');
        $this->assertSame('1092.24', $byKey['remuneration']->first()['amount']);
        $residual = $byKey['residual']->keyBy('partner_id');
        $this->assertSame('800.98', Money::toApiString($residual[$p10->id]['amount'])); // 800.976 → 800.98 half-up
        $this->assertSame('1601.95', Money::toApiString($residual[$p20a->id]['amount']));
        $this->assertSame('1601.95', Money::toApiString($residual[$p20b->id]['amount']));
        // Last residual member absorbs remainder so residual stage totals 8009.76
        $this->assertSame('4004.88', Money::toApiString($residual[$p50->id]['amount']));
    }

    public function test_same_beneficiary_in_remuneration_and_residual(): void
    {
        $ctx = $this->seedOperationalFleet('4DC');
        [$pA, $pB, $pC, $pD] = $this->makePartners($ctx, 4);

        $versionId = $this->createActivatedStagedScheme($ctx, [
            [
                'sort_order' => 1,
                'name' => 'Remuneration',
                'stage_key' => 'remuneration',
                'calculation_basis' => 'original_result',
                'allocation_method' => 'percentage',
                'line_type' => 'remuneration',
                'members' => [
                    ['partner_id' => $pA->id, 'sort_order' => 1, 'percentage' => '12'],
                ],
            ],
            [
                'sort_order' => 2,
                'name' => 'Residual',
                'stage_key' => 'residual',
                'calculation_basis' => 'remaining_result',
                'allocation_method' => 'percentage',
                'line_type' => 'residual',
                'members' => [
                    ['partner_id' => $pA->id, 'sort_order' => 1, 'percentage' => '25'],
                    ['partner_id' => $pB->id, 'sort_order' => 2, 'percentage' => '25'],
                    ['partner_id' => $pC->id, 'sort_order' => 3, 'percentage' => '25'],
                    ['partner_id' => $pD->id, 'sort_order' => 4, 'percentage' => '25'],
                ],
            ],
        ]);

        $run = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', [
            'distribution_scheme_version_id' => $versionId,
            'input_distributable_amount' => '10000.00',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.distribution_run');

        // 12% of 10000 = 1200; residual 8800 * 25% = 2200; combined A = 3400 (34%)
        $totals = collect($run['beneficiary_totals'])->keyBy('partner_id');
        $this->assertSame('3400.00', $totals[$pA->id]['total_amount']);
        $this->assertCount(2, collect($run['items'])->where('partner_id', $pA->id));
    }

    public function test_direct_percentage_scheme_and_negative_month(): void
    {
        $ctx = $this->seedOperationalFleet('4DN');
        [$a, $b, $c, $d] = $this->makePartners($ctx, 4);

        $scheme = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-schemes', [
            'name' => 'Direct March pattern',
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
        ])->assertCreated()->json('data.distribution_scheme');

        $versionId = $scheme['versions'][0]['id'];

        $this->asOwnerJson($ctx, 'PUT', "/api/v1/accounting/distribution-scheme-versions/{$versionId}/stages", [
            'stages' => [[
                'sort_order' => 1,
                'name' => 'Direct',
                'stage_key' => 'direct',
                'calculation_basis' => 'original_result',
                'allocation_method' => 'percentage',
                'line_type' => 'direct',
                'members' => [
                    ['partner_id' => $a->id, 'sort_order' => 1, 'percentage' => '50'],
                    ['partner_id' => $b->id, 'sort_order' => 2, 'percentage' => '15'],
                    ['partner_id' => $c->id, 'sort_order' => 3, 'percentage' => '15'],
                    ['partner_id' => $d->id, 'sort_order' => 4, 'percentage' => '20'],
                ],
            ]],
        ])->assertOk();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/distribution-scheme-versions/{$versionId}/activate", [
            'effective_from' => '2026-03-01',
        ])->assertOk();

        $pos = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', [
            'distribution_scheme_version_id' => $versionId,
            'input_distributable_amount' => '2461.00',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.distribution_run');

        $this->assertSame('1230.50', collect($pos['items'])->firstWhere('partner_id', $a->id)['amount']);
        $this->assertSame('2461.00', $pos['allocated_total_amount']);

        $neg = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', [
            'distribution_scheme_version_id' => $versionId,
            'input_distributable_amount' => '-73886.00',
            'period_label' => 'OCT-negative',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.distribution_run');

        $this->assertSame('-73886.00', $neg['allocated_total_amount']);
        $this->assertTrue(
            Money::compare(collect($neg['items'])->firstWhere('partner_id', $a->id)['amount'], '0.00') === -1,
        );
    }

    public function test_equal_split_residual_and_posting_blocked(): void
    {
        $ctx = $this->seedOperationalFleet('4DE');
        [$rem, $a, $b, $c, $d] = $this->makePartners($ctx, 5);

        $versionId = $this->createActivatedStagedScheme($ctx, [
            [
                'sort_order' => 1,
                'name' => 'Remuneration',
                'stage_key' => 'remuneration',
                'calculation_basis' => 'original_result',
                'allocation_method' => 'percentage',
                'line_type' => 'remuneration',
                'members' => [
                    ['partner_id' => $rem->id, 'sort_order' => 1, 'percentage' => '12'],
                ],
            ],
            [
                'sort_order' => 2,
                'name' => 'Equal residual',
                'stage_key' => 'residual',
                'calculation_basis' => 'remaining_result',
                'allocation_method' => 'equal_split',
                'line_type' => 'residual',
                'members' => [
                    ['partner_id' => $a->id, 'sort_order' => 1],
                    ['partner_id' => $b->id, 'sort_order' => 2],
                    ['partner_id' => $c->id, 'sort_order' => 3],
                    ['partner_id' => $d->id, 'sort_order' => 4],
                ],
            ],
        ]);

        // 5210 OCT pattern: 46257 → remun 5550.84; residual 40706.16 / 4 = 10176.54
        $run = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', [
            'distribution_scheme_version_id' => $versionId,
            'input_distributable_amount' => '46257.00',
            'lock_snapshot' => true,
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.distribution_run');

        $this->assertSame('snapshot_locked', $run['status']);
        $this->assertSame('5550.84', collect($run['items'])->firstWhere('stage_key', 'remuneration')['amount']);
        $residualAmounts = collect($run['items'])->where('stage_key', 'residual')->pluck('amount')->values();
        $this->assertSame(['10176.54', '10176.54', '10176.54', '10176.54'], $residualAmounts->all());

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/distribution-runs/{$run['id']}/attempt-post")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'distribution_posting_policy_blocked');

        $fresh = DistributionRun::query()->findOrFail($run['id']);
        $this->assertSame('posting_blocked', $fresh->posting_status->value);
        $this->assertNull($fresh->journal_entry_id);
    }

    public function test_scheme_snapshot_immutable_when_config_changes(): void
    {
        $ctx = $this->seedOperationalFleet('4DS');
        [$a, $b] = $this->makePartners($ctx, 2);

        $versionId = $this->createActivatedStagedScheme($ctx, [[
            'sort_order' => 1,
            'name' => 'Direct',
            'stage_key' => 'direct',
            'calculation_basis' => 'original_result',
            'allocation_method' => 'percentage',
            'line_type' => 'direct',
            'members' => [
                ['partner_id' => $a->id, 'sort_order' => 1, 'percentage' => '60'],
                ['partner_id' => $b->id, 'sort_order' => 2, 'percentage' => '40'],
            ],
        ]]);

        $run = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-runs/calculate', [
            'distribution_scheme_version_id' => $versionId,
            'input_distributable_amount' => '1000.00',
            'client_uuid' => (string) Str::uuid(),
        ])->assertCreated()->json('data.distribution_run');

        $schemeId = $run['distribution_scheme_id'];
        $newVersion = $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/distribution-schemes/{$schemeId}/versions")
            ->assertCreated()
            ->json('data.distribution_scheme_version');

        $this->asOwnerJson($ctx, 'PUT', "/api/v1/accounting/distribution-scheme-versions/{$newVersion['id']}/stages", [
            'stages' => [[
                'sort_order' => 1,
                'name' => 'Direct',
                'stage_key' => 'direct',
                'calculation_basis' => 'original_result',
                'allocation_method' => 'percentage',
                'line_type' => 'direct',
                'members' => [
                    ['partner_id' => $a->id, 'sort_order' => 1, 'percentage' => '50'],
                    ['partner_id' => $b->id, 'sort_order' => 2, 'percentage' => '50'],
                ],
            ]],
        ])->assertOk();

        $stored = $this->asOwnerJson($ctx, 'GET', "/api/v1/accounting/distribution-runs/{$run['id']}")
            ->assertOk()
            ->json('data.distribution_run');

        $this->assertSame('600.00', collect($stored['items'])->firstWhere('partner_id', $a->id)['amount']);
        $this->assertSame('60.000000', $stored['scheme_snapshot']['stages'][0]['members'][0]['percentage']);
    }

    public function test_driver_and_staff_cannot_manage_distribution(): void
    {
        $ctx = $this->seedOperationalFleet('4DX');

        $this->asDriverJson($ctx, 'POST', '/api/v1/accounting/distribution-schemes', [
            'name' => 'Nope',
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
        ])->assertForbidden();

        $this->asStaffJson($ctx, 'POST', '/api/v1/accounting/distribution-schemes', [
            'name' => 'Staff blocked',
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
        ])->assertForbidden();

        $this->assertFalse(
            RolePermissionRegistry::roleCan(TenantRole::Driver, 'distribution.schemes.manage'),
        );
        $this->assertFalse(
            RolePermissionRegistry::roleCan(TenantRole::OfficeStaff, 'distribution.schemes.manage'),
        );
    }

    /**
     * @return list<Partner>
     */
    private function makePartners(array $ctx, int $count): array
    {
        $partners = [];
        for ($i = 0; $i < $count; $i++) {
            $partners[] = Partner::factory()->create([
                'company_id' => $ctx['company']->id,
                'name' => 'Dist Partner '.$i,
            ]);
        }

        return $partners;
    }

    /**
     * @param  list<array<string, mixed>>  $stages
     */
    private function createActivatedStagedScheme(array $ctx, array $stages): int
    {
        $scheme = $this->asOwnerJson($ctx, 'POST', '/api/v1/accounting/distribution-schemes', [
            'name' => 'Scheme '.Str::random(6),
            'target_type' => 'vehicle',
            'vehicle_id' => $ctx['vehicle']->id,
        ])->assertCreated()->json('data.distribution_scheme');

        $versionId = $scheme['versions'][0]['id'];

        $this->asOwnerJson($ctx, 'PUT', "/api/v1/accounting/distribution-scheme-versions/{$versionId}/stages", [
            'stages' => $stages,
        ])->assertOk();

        $this->asOwnerJson($ctx, 'POST', "/api/v1/accounting/distribution-scheme-versions/{$versionId}/activate", [
            'effective_from' => now()->toDateString(),
        ])->assertOk();

        return $versionId;
    }
}
