<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FastagAccount;
use App\Domain\Fastag\Models\FastagVehicleMapping;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class FastagMappingService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsert(int $companyId, array $data, User $actor): FastagVehicleMapping
    {
        $account = FastagAccount::query()->where('company_id', $companyId)->whereKey($data['fastag_account_id'])->firstOrFail();
        $vehicle = Vehicle::query()->where('company_id', $companyId)->whereKey($data['vehicle_id'])->firstOrFail();

        // Never match by registration suffix — mapping requires explicit vehicle_id.
        if (! empty($data['vehicle_registration_suffix'])) {
            throw new AccountingException(
                'Vehicle mapping by registration suffix is not allowed (B-10).',
                'fastag_mapping_suffix_forbidden',
                422,
            );
        }

        return DB::transaction(function () use ($companyId, $account, $vehicle, $data, $actor) {
            $from = (string) $data['effective_from'];

            // Close overlapping open primary mappings for this vehicle.
            FastagVehicleMapping::query()
                ->where('company_id', $companyId)
                ->where('vehicle_id', $vehicle->id)
                ->whereNull('effective_to')
                ->where('is_primary', true)
                ->lockForUpdate()
                ->get()
                ->each(function (FastagVehicleMapping $open) use ($from): void {
                    $open->forceFill(['effective_to' => $from])->save();
                });

            $row = FastagVehicleMapping::query()->create([
                'company_id' => $companyId,
                'fastag_account_id' => $account->id,
                'vehicle_id' => $vehicle->id,
                'external_tag_id' => $data['external_tag_id'] ?? null,
                'masked_tag_id' => $data['masked_tag_id'] ?? $account->masked_tag_id,
                'effective_from' => $from,
                'effective_to' => $data['effective_to'] ?? null,
                'is_primary' => (bool) ($data['is_primary'] ?? true),
                'source' => $data['source'] ?? 'manual',
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->audit->log('fastag.mapping.upserted', $actor, $companyId, $row);

            return $row;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForAccount(int $companyId, int $accountId): array
    {
        $out = [];
        $rows = FastagVehicleMapping::query()
            ->where('company_id', $companyId)
            ->where('fastag_account_id', $accountId)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
        foreach ($rows as $m) {
            $out[] = [
                'id' => $m->id,
                'vehicle_id' => $m->vehicle_id,
                'external_tag_id' => $m->external_tag_id,
                'masked_tag_id' => $m->masked_tag_id,
                'effective_from' => $m->effective_from?->toDateString(),
                'effective_to' => $m->effective_to?->toDateString(),
                'is_primary' => $m->is_primary,
                'source' => $m->source,
            ];
        }

        return $out;
    }
}
