<?php

namespace Tests\Feature\Platform;

use App\Domain\Tenancy\Models\AuditEvent;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SaasTestHelpers;
use Tests\TestCase;

class PlatformReportExportTest extends TestCase
{
    use RefreshDatabase;
    use SaasTestHelpers;

    public function test_reports_export_and_audit_filters_stay_platform_aggregates(): void
    {
        $admin = $this->loginPlatformAdmin();
        $admin->forceFill(['name' => 'Report Actor'])->save();
        // Dated inside the requested period, so the result does not depend on the day the test runs.
        Company::factory()->create(['name' => 'Report Haul', 'created_at' => Carbon::parse('2026-11-29 10:00:00', 'Asia/Kolkata')]);
        AuditEvent::query()->create([
            'actor_user_id' => $admin->id,
            'action' => 'platform.report.checked',
            'created_at' => Carbon::parse('2026-11-29 10:00:00', 'Asia/Kolkata'),
        ]);

        $report = $this->getJson('/api/v1/platform/reports?from=2026-06-01&to=2026-11-29')->assertOk();
        $report->assertJsonPath('data.operations.fleet.vehicles', $report->json('data.operations.fleet.vehicles'));
        $this->assertIsInt($report->json('data.operations.fleet.drivers'));
        $this->assertIsArray($report->json('data.operations.trips'));
        $this->assertIsArray($report->json('data.operations.support'));
        $this->assertArrayNotHasKey('freight', $report->json('data'));
        $this->assertGreaterThanOrEqual(1, $report->json('data.companies.new_in_period'));

        $xlsx = $this->get('/api/v1/platform/reports/export?format=xlsx&from=2026-06-01&to=2026-11-29')->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->getContent());
        $pdf = $this->get('/api/v1/platform/reports/export?format=pdf&from=2026-06-01&to=2026-11-29')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $matched = $this->getJson('/api/v1/platform/audit-events?actor='.$admin->id.'&from=2026-11-29&to=2026-11-29')->assertOk();
        $this->assertTrue(collect($matched->json('data.audit_events'))->contains(fn (array $row): bool => $row['action'] === 'platform.report.checked'));
        $named = $this->getJson('/api/v1/platform/audit-events?actor=Report%20Actor&from=2026-11-29&to=2026-11-29')->assertOk();
        $this->assertTrue(collect($named->json('data.audit_events'))->contains(fn (array $row): bool => $row['action'] === 'platform.report.checked'));
        $this->getJson('/api/v1/platform/audit-events?from=2099-01-01&to=2099-01-02')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }
}
