<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DistributionPostingStatus;
use App\Domain\Accounting\Enums\DistributionRunStatus;
use App\Domain\Accounting\Enums\DistributionVersionStatus;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DistributionRun;
use App\Domain\Accounting\Models\DistributionRunItem;
use App\Domain\Accounting\Models\DistributionSchemeVersion;
use App\Domain\Shared\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DistributionRunService
{
    public function __construct(
        private readonly DistributionCalculationEngine $engine,
        private readonly DistributionSchemeService $schemes,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function calculate(array $data, User $actor): DistributionRun
    {
        $companyId = (int) $data['company_id'];
        $clientUuid = $data['client_uuid'] ?? null;

        if (is_string($clientUuid) && $clientUuid !== '') {
            $existing = DistributionRun::query()
                ->where('company_id', $companyId)
                ->where('client_uuid', $clientUuid)
                ->first();
            if ($existing !== null) {
                return $existing->load('items');
            }
        }

        return DB::transaction(function () use ($companyId, $data, $actor, $clientUuid) {
            /** @var DistributionSchemeVersion $version */
            $version = DistributionSchemeVersion::query()
                ->where('company_id', $companyId)
                ->whereKey($data['distribution_scheme_version_id'])
                ->with(['stages.members', 'scheme'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($version->status === DistributionVersionStatus::Draft) {
                $validation = $this->schemes->validateVersion($version);
                if (! $validation['ready']) {
                    throw new AccountingException(
                        'Cannot calculate incomplete draft: '.implode(' ', $validation['errors']),
                        'distribution_scheme_incomplete',
                    );
                }
            }

            $scheme = $version->scheme;
            if ($scheme === null) {
                throw new AccountingException('Scheme missing.', 'distribution_scheme_missing');
            }

            $amount = Money::normalize((string) $data['input_distributable_amount']);
            $result = $this->engine->calculate($version, $amount);
            $snapshot = $this->schemes->snapshotVersion($version);
            $readiness = $this->schemes->validateVersion($version);
            $readiness['posting_allowed'] = false;
            $readiness['posting_block'] = 'distribution_posting_policy_blocked';
            $readiness['open_decisions'] = ['DR-A01', 'DR-A09', 'DR-A16', 'DR-A17', 'DR-A18'];

            $lockSnapshot = (bool) ($data['lock_snapshot'] ?? false);

            $run = DistributionRun::query()->create([
                'company_id' => $companyId,
                'uuid' => (string) Str::uuid(),
                'client_uuid' => $clientUuid,
                'distribution_scheme_id' => $scheme->id,
                'distribution_scheme_version_id' => $version->id,
                'target_type' => $scheme->target_type,
                'vehicle_id' => $scheme->vehicle_id,
                'vehicle_group_id' => $scheme->vehicle_group_id,
                'accounting_period_id' => $data['accounting_period_id'] ?? null,
                'period_label' => $data['period_label'] ?? null,
                'result_date' => $data['result_date'] ?? null,
                'input_distributable_amount' => $amount,
                'allocated_total_amount' => $result['allocated_total'],
                'rounding_adjustment_amount' => $result['rounding_adjustment_total'],
                'status' => $lockSnapshot ? DistributionRunStatus::SnapshotLocked : DistributionRunStatus::Calculated,
                'posting_status' => DistributionPostingStatus::NotPosted,
                'scheme_snapshot' => $snapshot,
                'readiness' => $readiness,
                'beneficiary_totals' => $result['beneficiary_totals'],
                'calculated_at' => now(),
                'snapshot_locked_at' => $lockSnapshot ? now() : null,
                'snapshot_locked_by' => $lockSnapshot ? $actor->id : null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            foreach ($result['items'] as $item) {
                DistributionRunItem::query()->create([
                    'company_id' => $companyId,
                    'distribution_run_id' => $run->id,
                    ...$item,
                ]);
            }

            return $run->load('items');
        });
    }

    public function lockSnapshot(int $companyId, int $runId, User $actor): DistributionRun
    {
        return DB::transaction(function () use ($companyId, $runId, $actor) {
            /** @var DistributionRun $run */
            $run = DistributionRun::query()
                ->where('company_id', $companyId)
                ->whereKey($runId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($run->status === DistributionRunStatus::SnapshotLocked) {
                return $run->load('items');
            }

            if ($run->status !== DistributionRunStatus::Calculated && $run->status !== DistributionRunStatus::Preview) {
                throw new AccountingException('Run cannot be locked in current status.', 'distribution_run_invalid_status');
            }

            $run->status = DistributionRunStatus::SnapshotLocked;
            $run->snapshot_locked_at = now();
            $run->snapshot_locked_by = $actor->id;
            $run->updated_by = $actor->id;
            $run->save();

            return $run->load('items');
        });
    }

    /**
     * Journal posting is intentionally blocked until Phase 4F / CA decisions.
     *
     * @throws AccountingException always with code distribution_posting_policy_blocked
     */
    public function attemptPost(int $companyId, int $runId, User $actor): void
    {
        /** @var DistributionRun $run */
        $run = DistributionRun::query()
            ->where('company_id', $companyId)
            ->whereKey($runId)
            ->firstOrFail();

        $run->posting_status = DistributionPostingStatus::PostingBlocked;
        $run->posting_block_reason = 'Distribution journal posting deferred until DR-A01/A09/A16/A17/A18 and monthly close (Phase 4F+).';
        $run->updated_by = $actor->id;
        $run->save();

        throw new AccountingException(
            (string) $run->posting_block_reason,
            'distribution_posting_policy_blocked',
        );
    }
}
