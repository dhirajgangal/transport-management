<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\MonthlyClosing;
use App\Domain\Accounting\Models\MonthlyClosingCheck;
use App\Domain\Accounting\Models\ReportExport;
use App\Domain\Accounting\Services\AccountingAccess;
use App\Domain\Accounting\Services\Reporting\FinancialStatementService;
use App\Domain\Accounting\Services\Reporting\MonthlyClosingReadinessService;
use App\Domain\Accounting\Services\Reporting\MonthlyClosingService;
use App\Domain\Accounting\Services\Reporting\ProfitAndLossReportService;
use App\Domain\Accounting\Services\Reporting\ReportExportService;
use App\Domain\Accounting\Services\Reporting\ReportTableService;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Tenancy\Services\TenantContext;
use App\Domain\Trips\Models\Trip;
use App\Domain\Trips\Services\RoundTripReportBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Phase4FReportController extends Controller
{
    public function __construct(
        private readonly AccountingAccess $access,
        private readonly OperationalAccess $ops,
        private readonly TenantContext $tenant,
        private readonly ProfitAndLossReportService $pnl,
        private readonly FinancialStatementService $statements,
        private readonly MonthlyClosingReadinessService $readiness,
        private readonly MonthlyClosingService $closings,
        private readonly ReportExportService $exports,
        private readonly RoundTripReportBuilder $roundTrips,
        private readonly ReportTableService $tables,
    ) {}

    public function table(Request $request, string $type): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        abort_unless(in_array($type, ReportTableService::TYPES, true), 404);
        if (in_array($type, ReportTableService::PARTNER_TYPES, true) && ! $this->access->canReadCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital read required.', 403);
        }
        $data = $request->validate(ReportTableService::RULES + [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $table = $this->tables->build((int) $this->tenant->companyId(), $type, $data);
        $page = (int) ($data['page'] ?? 1);
        $size = (int) ($data['per_page'] ?? 50);
        $table['total_rows'] = count($table['rows']);
        $table['has_more'] = $page * $size < $table['total_rows'];
        $table['rows'] = array_slice($table['rows'], ($page - 1) * $size, $size);

        return ApiResponse::success(['report' => $table]);
    }

    public function monthlyVehicleProfit(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'period_code' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'vehicle_id' => ['required', 'integer'],
        ]);

        return ApiResponse::success([
            'report' => $this->pnl->monthlyVehicle(
                (int) $this->tenant->companyId(),
                (int) $data['vehicle_id'],
                $data['period_code'],
            ),
        ]);
    }

    public function monthlyGroupProfit(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'period_code' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'vehicle_group_id' => ['required', 'integer'],
        ]);

        return ApiResponse::success([
            'report' => $this->pnl->monthlyGroup(
                (int) $this->tenant->companyId(),
                (int) $data['vehicle_group_id'],
                $data['period_code'],
            ),
        ]);
    }

    public function monthlyCompanyProfit(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'period_code' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        return ApiResponse::success([
            'report' => $this->pnl->monthlyCompany((int) $this->tenant->companyId(), $data['period_code']),
        ]);
    }

    public function annualProfit(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'year_start' => ['required', 'date'],
            'year_end' => ['required', 'date', 'after_or_equal:year_start'],
        ]);

        return ApiResponse::success([
            'report' => $this->statements->annualProfit(
                (int) $this->tenant->companyId(),
                $data['year_start'],
                $data['year_end'],
            ),
        ]);
    }

    public function annualDistribution(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'year_start' => ['required', 'date'],
            'year_end' => ['required', 'date', 'after_or_equal:year_start'],
        ]);

        return ApiResponse::success([
            'report' => $this->statements->annualDistribution(
                (int) $this->tenant->companyId(),
                $data['year_start'],
                $data['year_end'],
            ),
        ]);
    }

    public function cashFlow(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
        ]);

        return ApiResponse::success([
            'report' => $this->statements->cashFlow(
                (int) $this->tenant->companyId(),
                $data['from_date'],
                $data['to_date'],
            ),
        ]);
    }

    public function trialBalance(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'as_of' => ['nullable', 'date'],
            'from_date' => ['nullable', 'date'],
        ]);

        return ApiResponse::success([
            'report' => $this->statements->trialBalance(
                (int) $this->tenant->companyId(),
                $data['as_of'] ?? null,
                $data['from_date'] ?? null,
            ),
        ]);
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'as_of' => ['nullable', 'date'],
        ]);

        return ApiResponse::success([
            'report' => $this->statements->balanceSheet(
                (int) $this->tenant->companyId(),
                $data['as_of'] ?? null,
            ),
        ]);
    }

    public function monthlyReadiness(Request $request): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $data = $request->validate([
            'period_code' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        return ApiResponse::success([
            'monthly_readiness' => $this->readiness->forPeriod(
                (int) $this->tenant->companyId(),
                $data['period_code'],
            ),
        ]);
    }

    public function roundTripReport(Request $request, int $trip): JsonResponse
    {
        if ($deny = $this->denyReports($request)) {
            return $deny;
        }
        $model = Trip::query()->where('company_id', (int) $this->tenant->companyId())->whereKey($trip)->firstOrFail();

        return ApiResponse::success([
            'round_trip_report' => $this->roundTrips->build($model),
        ]);
    }

    public function indexClosings(Request $request): JsonResponse
    {
        if ($deny = $this->denyClose($request, readOnly: true)) {
            return $deny;
        }

        $rows = collect($this->closings->list((int) $this->tenant->companyId()))
            ->map(fn (MonthlyClosing $c) => $this->closingPayload($c));

        return ApiResponse::success(['monthly_closings' => $rows]);
    }

    public function storeClosing(Request $request): JsonResponse
    {
        if ($deny = $this->denyClose($request)) {
            return $deny;
        }
        $data = $request->validate([
            'period_code' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $closing = $this->closings->prepare(
                (int) $this->tenant->companyId(),
                $data['period_code'],
                $request->user(),
                $data['notes'] ?? null,
            );
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['monthly_closing' => $this->closingPayload($closing)], status: 201);
    }

    public function showClosing(Request $request, int $monthlyClosing): JsonResponse
    {
        if ($deny = $this->denyClose($request, readOnly: true)) {
            return $deny;
        }
        $closing = $this->findClosing($monthlyClosing);

        return ApiResponse::success(['monthly_closing' => $this->closingPayload($closing->load(['checks', 'snapshot', 'period']))]);
    }

    public function validateClosing(Request $request, int $monthlyClosing): JsonResponse
    {
        if ($deny = $this->denyClose($request)) {
            return $deny;
        }
        try {
            $closing = $this->closings->validate($this->findClosing($monthlyClosing), $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['monthly_closing' => $this->closingPayload($closing)]);
    }

    public function calculateClosing(Request $request, int $monthlyClosing): JsonResponse
    {
        if ($deny = $this->denyClose($request)) {
            return $deny;
        }
        try {
            $closing = $this->closings->calculate($this->findClosing($monthlyClosing), $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['monthly_closing' => $this->closingPayload($closing)]);
    }

    public function reviewClosing(Request $request, int $monthlyClosing): JsonResponse
    {
        if ($deny = $this->denyClose($request)) {
            return $deny;
        }
        try {
            $closing = $this->closings->review($this->findClosing($monthlyClosing), $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['monthly_closing' => $this->closingPayload($closing)]);
    }

    public function finalizeClosing(Request $request, int $monthlyClosing): JsonResponse
    {
        if ($deny = $this->denyClose($request)) {
            return $deny;
        }
        try {
            $this->closings->attemptFinalize($this->findClosing($monthlyClosing), $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::error('closing_policy_blocked', 'Final closing blocked.', 422);
    }

    public function indexExports(Request $request): JsonResponse
    {
        if ($deny = $this->denyExport($request)) {
            return $deny;
        }
        $rows = ReportExport::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (ReportExport $e) => $this->exportPayload($e));

        return ApiResponse::success(['report_exports' => $rows]);
    }

    public function storeExport(Request $request): JsonResponse
    {
        if ($deny = $this->denyExport($request)) {
            return $deny;
        }
        $data = $request->validate([
            'report_type' => ['required', 'string', 'max:64'],
            'format' => ['required', 'in:xlsx,pdf'],
            'locale' => ['nullable', 'in:en,hi,gu'],
            'period_code' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date'],
            'scope_type' => ['nullable', 'string', 'max:16'],
            'scope_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'filters' => ['nullable', 'array'],
        ]);
        $needed = [
            'party_ledger' => 'ledger.party.manage', 'pump_ledger' => 'ledger.pump.manage',
            'payment_account_statement' => 'accounting.read', 'fastag_statement' => 'fastag.read',
            'capital_statement' => 'accounting.read', 'driver_ledger' => 'accounting.read',
        ][$data['report_type']] ?? null;
        // Exporting a report table needs the same access as reading it on screen.
        if (str_starts_with($data['report_type'], 'table_')) {
            if ($deny = $this->denyReports($request)) {
                return $deny;
            }
            validator($data['filters'] ?? [], ReportTableService::RULES)->validate();
            if (in_array(substr($data['report_type'], 6), ReportTableService::PARTNER_TYPES, true) && ! $this->access->canReadCapital($request->user())) {
                return ApiResponse::error('forbidden', 'Capital read required.', 403);
            }
        }
        if (in_array($data['report_type'], ['partner_current_statement', 'distribution_run'], true) && ! $this->access->canReadCapital($request->user())) {
            return ApiResponse::error('forbidden', 'Capital read required.', 403);
        }
        if ($needed !== null && ! $this->ops->can($request->user(), $needed) && ! $this->access->canRead($request->user())) {
            return ApiResponse::error('forbidden', 'Statement access required.', 403);
        }
        try {
            $export = $this->exports->request((int) $this->tenant->companyId(), $data, $request->user());
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        return ApiResponse::success(['report_export' => $this->exportPayload($export)], status: 201);
    }

    public function showExport(Request $request, int $reportExport): JsonResponse
    {
        if ($deny = $this->denyExport($request)) {
            return $deny;
        }

        return ApiResponse::success([
            'report_export' => $this->exportPayload($this->findExport($reportExport)),
        ]);
    }

    public function downloadExport(Request $request, int $reportExport): StreamedResponse|JsonResponse
    {
        if ($deny = $this->denyExport($request)) {
            return $deny;
        }
        try {
            $export = $this->exports->markDownloaded($this->findExport($reportExport));
        } catch (AccountingException $e) {
            return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
        }

        if ($export->storage_path === null || ! Storage::disk($export->disk)->exists($export->storage_path)) {
            return ApiResponse::error('export_unavailable', 'Export file missing.', 404);
        }

        return Storage::disk($export->disk)->download(
            $export->storage_path,
            $export->original_filename ?? 'report.bin',
            ['Content-Type' => $export->mime_type ?? 'application/octet-stream'],
        );
    }

    private function findClosing(int $id): MonthlyClosing
    {
        return MonthlyClosing::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findExport(int $id): ReportExport
    {
        return ReportExport::query()
            ->where('company_id', (int) $this->tenant->companyId())
            ->whereKey($id)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function closingPayload(MonthlyClosing $c): array
    {
        return [
            'id' => $c->id,
            'uuid' => $c->uuid,
            'period_code' => $c->period_code,
            'year' => $c->year,
            'month' => $c->month,
            'status' => EnumValue::toString($c->status),
            'has_blocking_issues' => (bool) $c->has_blocking_issues,
            'final_close_blocked' => (bool) $c->final_close_blocked,
            'final_close_block_code' => $c->final_close_block_code,
            'readiness_payload' => $c->readiness_payload,
            'preview_payload' => $c->preview_payload,
            'prepared_at' => DateValue::toIso8601($c->prepared_at),
            'validated_at' => DateValue::toIso8601($c->validated_at),
            'calculated_at' => DateValue::toIso8601($c->calculated_at),
            'reviewed_at' => DateValue::toIso8601($c->reviewed_at),
            'checks' => $c->relationLoaded('checks')
                ? $c->checks->map(static fn (MonthlyClosingCheck $ch): array => [
                    'check_code' => $ch->check_code,
                    'severity' => $ch->severity,
                    'message' => $ch->message,
                    'impact' => $ch->impact,
                ])->all()
                : null,
            'report_snapshot_id' => $c->report_snapshot_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function exportPayload(ReportExport $e): array
    {
        return [
            'id' => $e->id,
            'uuid' => $e->uuid,
            'report_type' => $e->report_type,
            'format' => $e->format,
            'status' => EnumValue::toString($e->status),
            'locale' => $e->locale,
            'period_code' => $e->period_code,
            'from_date' => $e->fromDateString(),
            'to_date' => $e->toDateString(),
            'scope_type' => $e->scope_type,
            'scope_id' => $e->scope_id,
            'original_filename' => $e->original_filename,
            'mime_type' => $e->mime_type,
            'byte_size' => $e->byte_size,
            'checksum_sha256' => $e->checksum_sha256,
            'expires_at' => DateValue::toIso8601($e->expires_at),
            'download_count' => $e->download_count,
            'downloadable' => $e->isDownloadable(),
        ];
    }

    private function denyReports(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot access financial reports.', 403);
        }
        if (! $this->access->canRead($request->user())
            && ! $this->ops->can($request->user(), 'reports.profit.read')
            && ! $this->ops->can($request->user(), 'reports.read')) {
            return ApiResponse::error('forbidden', 'Report access required.', 403);
        }

        return null;
    }

    private function denyClose(Request $request, bool $readOnly = false): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot manage month closing.', 403);
        }
        if ($readOnly) {
            if (! $this->access->canRead($request->user())
                && ! $this->ops->can($request->user(), 'accounting.review')
                && ! $this->ops->can($request->user(), 'accounting.close')) {
                return ApiResponse::error('forbidden', 'Closing review access required.', 403);
            }

            return null;
        }
        if (! $this->access->canManage($request->user())
            && ! $this->ops->can($request->user(), 'accounting.close')
            && ! $this->ops->can($request->user(), 'accounting.review')
            && ! $this->ops->can($request->user(), 'period.lock')) {
            return ApiResponse::error('forbidden', 'Closing permission required.', 403);
        }

        return null;
    }

    private function denyExport(Request $request): ?JsonResponse
    {
        if ($this->ops->isDriver($request->user())) {
            return ApiResponse::error('forbidden', 'Drivers cannot export financial reports.', 403);
        }
        if (! $this->ops->can($request->user(), 'reports.export')
            && ! $this->ops->can($request->user(), 'reports.profit.read')
            && ! $this->access->canManage($request->user())) {
            return ApiResponse::error('forbidden', 'Report export permission required.', 403);
        }

        return null;
    }
}
