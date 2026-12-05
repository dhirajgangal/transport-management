<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Accounting\Models\DriverSalaryAdvance;
use App\Domain\Accounting\Models\DriverSalaryHistory;
use App\Domain\Accounting\Models\DriverSalaryRecord;
use App\Domain\Accounting\Services\DriverSalaryLedgerService;
use App\Domain\Fleet\Models\Driver;
use App\Domain\Fleet\Models\DriverCompensationEntry;
use App\Domain\Shared\Support\ApiResponse;
use App\Domain\Shared\Support\DateValue;
use App\Domain\Shared\Support\EnumValue;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\OperationalAccess;
use App\Domain\Trips\Models\Trip;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only pay history of one driver: their own, or for those who may read the accounts. */
class DriverPayController extends Controller
{
    public function __construct(
        private readonly DriverSalaryLedgerService $salaryLedger, private readonly OperationalAccess $access) {}

    public function mine(Request $request): JsonResponse
    {
        $driverId = $this->access->isDriver($request->user()) ? $this->access->driverProfileId($request->user()) : null;

        return $driverId === null
            ? ApiResponse::error('forbidden', 'Only a driver has an own pay view.', 403)
            : $this->pay($request, $driverId);
    }

    public function show(Request $request, int $driver): JsonResponse
    {
        if (! $this->access->can($request->user(), 'accounting.read')) {
            return ApiResponse::error('forbidden', 'Not allowed.', 403);
        }

        return $this->pay($request, $driver);
    }

    private function pay(Request $request, int $driverId): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'type' => ['nullable', 'in:'.implode(',', DriverSalaryLedgerService::TYPES)],
        ]);
        $driver = Driver::query()->withTrashed()->findOrFail($driverId);

        $entries = DriverCompensationEntry::query()->where('driver_id', $driver->id)->orderByDesc('id')->limit(100)->get();
        $tripNumbers = Trip::query()->whereIn('id', $entries->pluck('trip_id'))->pluck('trip_number', 'id');

        return ApiResponse::success(['driver_pay' => [
            'salary_ledger' => $this->salaryLedger->statement((int) $driver->company_id, $driver->id, $filters),
            'salary_advances' => DriverSalaryAdvance::query()->where('driver_id', $driver->id)->orderByDesc('id')->limit(60)->get()
                ->map(fn (DriverSalaryAdvance $a): array => [
                    'id' => $a->id,
                    'advance_date' => DateValue::toDateString($a->advance_date),
                    'amount' => Money::toApiString($a->amount),
                    'unallocated_amount' => Money::subtract(Money::toApiString($a->amount), Money::toApiString($a->allocated_amount)),
                ])->all(),
            'driver_id' => $driver->id,
            'driver_name' => $driver->name,
            'compensation_type' => $driver->compensation_type !== null ? EnumValue::toString($driver->compensation_type) : null,
            'salary_history' => DriverSalaryHistory::query()->where('driver_id', $driver->id)->orderByDesc('effective_from')->get()
                ->map(fn (DriverSalaryHistory $h) => [
                    'id' => $h->id,
                    'monthly_salary_amount' => $h->monthly_salary_amount !== null ? Money::toApiString($h->monthly_salary_amount) : null,
                    'effective_from' => DateValue::toDateString($h->effective_from),
                    'effective_to' => DateValue::toDateString($h->effective_to),
                ])->all(),
            'salary_records' => DriverSalaryRecord::query()->where('driver_id', $driver->id)->orderByDesc('period_start')->limit(60)->get()
                ->map(fn (DriverSalaryRecord $r) => [
                    'id' => $r->id,
                    'period_label' => $r->period_label,
                    'payable_amount' => Money::toApiString($r->payable_amount),
                    'paid_amount' => Money::toApiString($r->paid_amount),
                    'advance_allocated_amount' => Money::toApiString($r->advance_allocated_amount ?? '0'),
                    'outstanding_amount' => Money::toApiString($r->outstanding_amount),
                    'status' => EnumValue::toString($r->status),
                ])->all(),
            'compensation_entries' => $entries
                ->map(fn (DriverCompensationEntry $e) => [
                    'id' => $e->id,
                    'trip_id' => $e->trip_id,
                    'trip_number' => $tripNumbers[$e->trip_id] ?? null,
                    'compensation_type' => EnumValue::toString($e->compensation_type_snapshot),
                    'days' => $e->days,
                    'rate_snapshot' => Money::toApiString($e->rate_snapshot),
                    'amount' => Money::toApiString($e->amount),
                    'paid_amount' => Money::toApiString($e->paid_amount ?? '0'),
                    'posting_status' => (string) ($e->posting_status ?: 'unposted'),
                    'entry_date' => DateValue::toDateString($e->entry_date),
                ])->all(),
        ]]);
    }
}
