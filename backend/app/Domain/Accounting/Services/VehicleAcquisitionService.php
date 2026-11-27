<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\AcquisitionCapitalizationStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\VehicleAcquisition;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Captures workbook investment basis / acquisition inputs.
 * Does NOT auto-capitalize to vehicle assets (ADR-025 / DR-A11).
 */
final class VehicleAcquisitionService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     company_id: int,
     *     vehicle_id: int,
     *     acquisition_date: string,
     *     investment_basis_amount: string,
     *     purchase_price_amount?: string|null,
     *     other_costs_amount?: string|null,
     *     source_reference?: string|null,
     *     component_breakdown?: array<string, mixed>|null,
     *     notes?: string|null
     * }  $data
     */
    public function record(array $data, User $actor): VehicleAcquisition
    {
        return DB::transaction(function () use ($data, $actor) {
            $companyId = (int) $data['company_id'];
            $vehicle = Vehicle::query()->where('company_id', $companyId)->whereKey($data['vehicle_id'])->firstOrFail();

            $basis = Money::normalize((string) $data['investment_basis_amount']);
            if (! Money::isPositive($basis)) {
                throw new AccountingException('Investment basis must be positive.', 'invalid_investment_basis', 422);
            }

            $purchase = array_key_exists('purchase_price_amount', $data) && is_string($data['purchase_price_amount'])
                ? Money::normalize($data['purchase_price_amount'])
                : null;
            $other = array_key_exists('other_costs_amount', $data) && is_string($data['other_costs_amount'])
                ? Money::normalize($data['other_costs_amount'])
                : null;

            $row = VehicleAcquisition::query()->create([
                'company_id' => $companyId,
                'vehicle_id' => $vehicle->id,
                'acquisition_date' => $data['acquisition_date'],
                'investment_basis_amount' => $basis,
                'purchase_price_amount' => $purchase,
                'other_costs_amount' => $other,
                'currency' => 'INR',
                'capitalization_status' => AcquisitionCapitalizationStatus::Uncapitalized,
                'source_reference' => $data['source_reference'] ?? null,
                'component_breakdown' => $data['component_breakdown'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogger->log('vehicle_acquisition.recorded', $actor, $companyId, $row);

            return $row;
        });
    }

    /**
     * Blocked until DR-A11 capitalization mapping is approved.
     */
    public function attemptCapitalize(VehicleAcquisition $acquisition): never
    {
        throw new AccountingException(
            'Automatic/full vehicle capitalization is blocked until DR-A11 capitalization mapping is approved. Investment basis remains an uncapitalized acquisition input (ADR-025).',
            'capitalization_policy_blocked',
            422,
        );
    }

    public function markPendingMapping(VehicleAcquisition $acquisition, User $actor): VehicleAcquisition
    {
        if ($acquisition->capitalization_status === AcquisitionCapitalizationStatus::Capitalized) {
            throw new AccountingException('Already capitalized.', 'already_capitalized', 422);
        }

        $acquisition->capitalization_status = AcquisitionCapitalizationStatus::PendingMapping;
        $acquisition->updated_by = $actor->id;
        $acquisition->save();

        $this->auditLogger->log('vehicle_acquisition.pending_mapping', $actor, (int) $acquisition->company_id, $acquisition);

        return $acquisition->fresh();
    }
}
