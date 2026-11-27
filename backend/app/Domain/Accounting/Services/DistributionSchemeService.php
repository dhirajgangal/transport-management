<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DistributionAllocationMethod;
use App\Domain\Accounting\Enums\DistributionCalculationBasis;
use App\Domain\Accounting\Enums\DistributionSchemeStatus;
use App\Domain\Accounting\Enums\DistributionTargetType;
use App\Domain\Accounting\Enums\DistributionVersionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DistributionScheme;
use App\Domain\Accounting\Models\DistributionSchemeVersion;
use App\Domain\Accounting\Models\DistributionStage;
use App\Domain\Accounting\Models\DistributionStageMember;
use App\Domain\Fleet\Models\Partner;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleGroup;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DistributionSchemeService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createScheme(array $data, User $actor): DistributionScheme
    {
        $companyId = (int) $data['company_id'];
        $targetType = DistributionTargetType::from((string) $data['target_type']);

        $vehicleId = $data['vehicle_id'] ?? null;
        $groupId = $data['vehicle_group_id'] ?? null;

        if ($targetType === DistributionTargetType::Vehicle) {
            if ($vehicleId === null) {
                throw new AccountingException('vehicle_id required for vehicle schemes.', 'validation_error');
            }
            Vehicle::query()->whereKey($vehicleId)->firstOrFail();
            $groupId = null;
        } else {
            if ($groupId === null) {
                throw new AccountingException('vehicle_group_id required for group schemes.', 'validation_error');
            }
            VehicleGroup::query()->whereKey($groupId)->firstOrFail();
            $vehicleId = null;
        }

        return DB::transaction(function () use ($companyId, $data, $targetType, $vehicleId, $groupId, $actor) {
            $scheme = DistributionScheme::query()->create([
                'company_id' => $companyId,
                'uuid' => (string) Str::uuid(),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'target_type' => $targetType,
                'vehicle_id' => $vehicleId,
                'vehicle_group_id' => $groupId,
                'status' => DistributionSchemeStatus::Draft,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            DistributionSchemeVersion::query()->create([
                'company_id' => $companyId,
                'uuid' => (string) Str::uuid(),
                'distribution_scheme_id' => $scheme->id,
                'version_number' => 1,
                'status' => DistributionVersionStatus::Draft,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            return $scheme->fresh(['versions.stages.members']) ?? $scheme;
        });
    }

    /**
     * Replace draft version stages atomically.
     *
     * @param  list<array<string, mixed>>  $stages
     */
    public function replaceDraftStages(int $companyId, int $versionId, array $stages, User $actor): DistributionSchemeVersion
    {
        return DB::transaction(function () use ($companyId, $versionId, $stages, $actor) {
            /** @var DistributionSchemeVersion $version */
            $version = DistributionSchemeVersion::query()
                ->where('company_id', $companyId)
                ->whereKey($versionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($version->status !== DistributionVersionStatus::Draft) {
                throw new AccountingException('Only draft versions can be edited.', 'distribution_version_immutable');
            }

            DistributionStage::query()->where('distribution_scheme_version_id', $version->id)->delete();

            foreach ($stages as $stageData) {
                $basis = DistributionCalculationBasis::from((string) $stageData['calculation_basis']);
                $method = DistributionAllocationMethod::from((string) $stageData['allocation_method']);

                $stage = DistributionStage::query()->create([
                    'company_id' => $companyId,
                    'distribution_scheme_version_id' => $version->id,
                    'sort_order' => (int) $stageData['sort_order'],
                    'name' => $stageData['name'],
                    'stage_key' => $stageData['stage_key'],
                    'calculation_basis' => $basis,
                    'allocation_method' => $method,
                    'line_type' => $stageData['line_type'] ?? $stageData['stage_key'],
                ]);

                foreach ($stageData['members'] as $memberData) {
                    Partner::query()->whereKey($memberData['partner_id'])->firstOrFail();
                    $percentage = null;
                    if ($method === DistributionAllocationMethod::Percentage) {
                        if (! isset($memberData['percentage'])) {
                            throw new AccountingException('percentage required for percentage stages.', 'validation_error');
                        }
                        $percentage = bcadd((string) $memberData['percentage'], '0', 6);
                    }

                    DistributionStageMember::query()->create([
                        'company_id' => $companyId,
                        'distribution_stage_id' => $stage->id,
                        'partner_id' => (int) $memberData['partner_id'],
                        'sort_order' => (int) $memberData['sort_order'],
                        'percentage' => $percentage,
                    ]);
                }
            }

            $version->updated_by = $actor->id;
            $version->save();

            return $version->fresh(['stages.members']) ?? $version;
        });
    }

    /**
     * @return array{ready: bool, errors: list<string>, warnings: list<string>}
     */
    public function validateVersion(DistributionSchemeVersion $version): array
    {
        $errors = [];
        $warnings = [];
        $version->loadMissing(['stages.members', 'scheme']);

        if ($version->stages->isEmpty()) {
            $errors[] = 'At least one stage is required.';
        }

        foreach ($version->stages as $stage) {
            if ($stage->members->isEmpty()) {
                $errors[] = "Stage {$stage->stage_key} has no members.";

                continue;
            }

            if ($stage->allocation_method === DistributionAllocationMethod::Percentage) {
                $sum = '0';
                foreach ($stage->members as $member) {
                    if ($member->percentage === null) {
                        $errors[] = "Stage {$stage->stage_key} member {$member->partner_id} missing percentage.";

                        continue;
                    }
                    $sum = bcadd($sum, (string) $member->percentage, 6);
                }

                if ($stage->calculation_basis === DistributionCalculationBasis::RemainingResult
                    && bccomp($sum, '100.000000', 6) !== 0) {
                    $errors[] = "Stage {$stage->stage_key} remaining_result percentages must total 100 (got {$sum}).";
                }

                if ($stage->calculation_basis === DistributionCalculationBasis::OriginalResult
                    && bccomp($sum, '0', 6) <= 0) {
                    $errors[] = "Stage {$stage->stage_key} original_result percentages must be positive.";
                }
            }
        }

        // Advisory: vehicle vs group exclusivity (DR-A18 unresolved).
        $scheme = $version->scheme;
        if ($scheme !== null && $scheme->target_type === DistributionTargetType::Vehicle && $scheme->vehicle_id) {
            $groupConflict = DistributionScheme::query()
                ->where('company_id', $scheme->company_id)
                ->where('target_type', DistributionTargetType::VehicleGroup)
                ->where('status', DistributionSchemeStatus::Active)
                ->whereHas('vehicleGroup.members', fn ($q) => $q->where('vehicle_id', $scheme->vehicle_id))
                ->exists();
            if ($groupConflict) {
                $warnings[] = 'Active vehicle-group scheme may cover this vehicle (DR-A18 exclusivity unresolved).';
            }
        }

        return [
            'ready' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    public function activateVersion(
        int $companyId,
        int $versionId,
        string $effectiveFrom,
        ?string $effectiveTo,
        User $actor,
    ): DistributionSchemeVersion {
        return DB::transaction(function () use ($companyId, $versionId, $effectiveFrom, $effectiveTo, $actor) {
            /** @var DistributionSchemeVersion $version */
            $version = DistributionSchemeVersion::query()
                ->where('company_id', $companyId)
                ->whereKey($versionId)
                ->with(['stages.members', 'scheme'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($version->status !== DistributionVersionStatus::Draft) {
                throw new AccountingException('Only draft versions can be activated.', 'distribution_version_not_draft');
            }

            $validation = $this->validateVersion($version);
            if (! $validation['ready']) {
                throw new AccountingException(
                    'Scheme version is incomplete: '.implode(' ', $validation['errors']),
                    'distribution_scheme_incomplete',
                );
            }

            $scheme = $version->scheme;
            if ($scheme === null) {
                throw new AccountingException('Scheme missing.', 'distribution_scheme_missing');
            }

            $this->assertNoOverlappingActive($scheme, $effectiveFrom, $effectiveTo, $version->id);

            // Supersede other active versions on this scheme.
            DistributionSchemeVersion::query()
                ->where('distribution_scheme_id', $scheme->id)
                ->where('status', DistributionVersionStatus::Active)
                ->where('id', '!=', $version->id)
                ->update([
                    'status' => DistributionVersionStatus::Superseded,
                    'superseded_at' => now(),
                    'updated_by' => $actor->id,
                ]);

            $version->status = DistributionVersionStatus::Active;
            $version->effective_from = Carbon::parse($effectiveFrom)->startOfDay();
            $version->effective_to = $effectiveTo !== null
                ? Carbon::parse($effectiveTo)->startOfDay()
                : null;
            $version->activated_at = now();
            $version->activated_by = $actor->id;
            $version->updated_by = $actor->id;
            $version->save();

            $scheme->status = DistributionSchemeStatus::Active;
            $scheme->updated_by = $actor->id;
            $scheme->save();

            return $version->fresh(['stages.members', 'scheme']) ?? $version;
        });
    }

    public function createNewDraftVersion(int $companyId, int $schemeId, User $actor): DistributionSchemeVersion
    {
        return DB::transaction(function () use ($companyId, $schemeId, $actor) {
            $scheme = DistributionScheme::query()->where('company_id', $companyId)->whereKey($schemeId)->lockForUpdate()->firstOrFail();
            $next = (int) DistributionSchemeVersion::query()
                ->where('distribution_scheme_id', $scheme->id)
                ->max('version_number') + 1;

            return DistributionSchemeVersion::query()->create([
                'company_id' => $companyId,
                'uuid' => (string) Str::uuid(),
                'distribution_scheme_id' => $scheme->id,
                'version_number' => $next,
                'status' => DistributionVersionStatus::Draft,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });
    }

    /**
     * Immutable snapshot of a version for run storage.
     *
     * @return array<string, mixed>
     */
    public function snapshotVersion(DistributionSchemeVersion $version): array
    {
        $version->loadMissing(['stages.members', 'scheme']);
        $scheme = $version->scheme;

        return [
            'scheme' => [
                'id' => $scheme?->id,
                'uuid' => $scheme?->uuid,
                'name' => $scheme?->name,
                'target_type' => $scheme?->target_type?->value,
                'vehicle_id' => $scheme?->vehicle_id,
                'vehicle_group_id' => $scheme?->vehicle_group_id,
            ],
            'version' => [
                'id' => $version->id,
                'uuid' => $version->uuid,
                'version_number' => $version->version_number,
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
            ],
            'stages' => $version->stages->map(fn (DistributionStage $stage) => [
                'sort_order' => $stage->sort_order,
                'name' => $stage->name,
                'stage_key' => $stage->stage_key,
                'calculation_basis' => $stage->calculation_basis->value,
                'allocation_method' => $stage->allocation_method->value,
                'line_type' => $stage->line_type,
                'members' => $stage->members->map(fn (DistributionStageMember $m) => [
                    'partner_id' => $m->partner_id,
                    'sort_order' => $m->sort_order,
                    'percentage' => $m->percentage !== null ? bcadd((string) $m->percentage, '0', 6) : null,
                ])->values()->all(),
            ])->values()->all(),
            'snapshot_at' => now()->toIso8601String(),
            'rounding_policy' => 'half_up_last_member_provisional_DR_A17',
        ];
    }

    private function assertNoOverlappingActive(
        DistributionScheme $scheme,
        string $effectiveFrom,
        ?string $effectiveTo,
        int $ignoreVersionId,
    ): void {
        $query = DistributionSchemeVersion::query()
            ->where('company_id', $scheme->company_id)
            ->where('status', DistributionVersionStatus::Active)
            ->where('id', '!=', $ignoreVersionId)
            ->whereHas('scheme', function ($q) use ($scheme) {
                $q->where('target_type', $scheme->target_type);
                if ($scheme->target_type === DistributionTargetType::Vehicle) {
                    $q->where('vehicle_id', $scheme->vehicle_id);
                } else {
                    $q->where('vehicle_group_id', $scheme->vehicle_group_id);
                }
            });

        foreach ($query->get() as $other) {
            if ($this->datesOverlap($effectiveFrom, $effectiveTo, $other->effective_from?->toDateString(), $other->effective_to?->toDateString())) {
                throw new AccountingException(
                    'Overlapping active scheme version exists for this target.',
                    'distribution_scheme_overlap',
                );
            }
        }
    }

    private function datesOverlap(?string $fromA, ?string $toA, ?string $fromB, ?string $toB): bool
    {
        $fromA = $fromA ?? '0001-01-01';
        $toA = $toA ?? '9999-12-31';
        $fromB = $fromB ?? '0001-01-01';
        $toB = $toB ?? '9999-12-31';

        return $fromA <= $toB && $fromB <= $toA;
    }
}
