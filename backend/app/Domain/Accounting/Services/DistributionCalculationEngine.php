<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Enums\DistributionAllocationMethod;
use App\Domain\Accounting\Enums\DistributionCalculationBasis;
use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\DistributionSchemeVersion;
use App\Domain\Accounting\Models\DistributionStage;
use App\Domain\Accounting\Models\DistributionStageMember;
use App\Domain\Shared\Support\Money;
use Illuminate\Support\Collection;

/**
 * Config-driven multi-stage distribution calculator (ADR-023).
 *
 * Rounding: half-up per line; remainder paisa adjusted on the last member of each stage
 * (provisional pending DR-A17). Negatives preserved (DR-C09).
 */
final class DistributionCalculationEngine
{
    /**
     * @return array{
     *   items: list<array<string, mixed>>,
     *   allocated_total: string,
     *   rounding_adjustment_total: string,
     *   beneficiary_totals: list<array{partner_id: int, total_amount: string}>,
     *   remaining_after: string
     * }
     */
    public function calculate(DistributionSchemeVersion $version, string $distributableAmount): array
    {
        $original = Money::normalize($distributableAmount);
        $remaining = $original;
        $items = [];
        $roundingTotal = '0.00';

        $stages = $version->stages()->with('members')->orderBy('sort_order')->get();
        if ($stages->isEmpty()) {
            throw new AccountingException('Scheme version has no stages.', 'distribution_scheme_incomplete');
        }

        foreach ($stages as $stage) {
            /** @var DistributionStage $stage */
            $basis = match ($stage->calculation_basis) {
                DistributionCalculationBasis::OriginalResult => $original,
                DistributionCalculationBasis::RemainingResult => $remaining,
            };

            $stageResult = $this->allocateStage($stage, $basis);
            foreach ($stageResult['items'] as $item) {
                $items[] = $item;
            }
            $roundingTotal = Money::add($roundingTotal, $stageResult['rounding_adjustment']);
            $remaining = Money::subtract($remaining, $stageResult['stage_total']);
        }

        $allocated = '0.00';
        foreach ($items as $item) {
            $allocated = Money::add($allocated, $item['amount']);
        }

        if (Money::compare($allocated, $original) !== 0 && $items !== []) {
            $diff = Money::subtract($original, $allocated);
            $last = count($items) - 1;
            $items[$last]['amount'] = Money::add($items[$last]['amount'], $diff);
            $items[$last]['is_rounding_adjustment'] = true;
            $allocated = $original;
            $roundingTotal = Money::add($roundingTotal, $diff);
            $remaining = '0.00';
        }

        return [
            'items' => $items,
            'allocated_total' => $allocated,
            'rounding_adjustment_total' => $roundingTotal,
            'beneficiary_totals' => $this->consolidateBeneficiaries($items),
            'remaining_after' => $remaining,
        ];
    }

    /**
     * @return array{items: list<array<string, mixed>>, stage_total: string, rounding_adjustment: string}
     */
    private function allocateStage(DistributionStage $stage, string $basisAmount): array
    {
        /** @var Collection<int, DistributionStageMember> $members */
        $members = $stage->members->sortBy('sort_order')->values();
        if ($members->isEmpty()) {
            throw new AccountingException(
                "Stage {$stage->stage_key} has no members.",
                'distribution_scheme_incomplete',
            );
        }

        return match ($stage->allocation_method) {
            DistributionAllocationMethod::Percentage => $this->allocatePercentage($stage, $members, $basisAmount),
            DistributionAllocationMethod::EqualSplit => $this->allocateEqual($stage, $members, $basisAmount),
        };
    }

    /**
     * @param  Collection<int, DistributionStageMember>  $members
     * @return array{items: list<array<string, mixed>>, stage_total: string, rounding_adjustment: string}
     */
    private function allocatePercentage(DistributionStage $stage, Collection $members, string $basisAmount): array
    {
        $percentSum = '0';
        foreach ($members as $member) {
            if ($member->percentage === null) {
                throw new AccountingException(
                    "Stage {$stage->stage_key} member missing percentage.",
                    'distribution_scheme_incomplete',
                );
            }
            $percentSum = bcadd($percentSum, (string) $member->percentage, 6);
        }

        $targetStageTotal = Money::percentOf($basisAmount, $percentSum);
        $items = [];
        $running = '0.00';
        $lastIndex = $members->count() - 1;
        $rounding = '0.00';

        foreach ($members as $index => $member) {
            $pctNormalized = bcadd((string) $member->percentage, '0', 6);
            $raw = Money::percentOf($basisAmount, $pctNormalized);

            if ($index === $lastIndex) {
                $amount = Money::subtract($targetStageTotal, $running);
                $isAdj = Money::compare($amount, $raw) !== 0;
                if ($isAdj) {
                    $rounding = Money::subtract($amount, $raw);
                }
            } else {
                $amount = $raw;
                $isAdj = false;
                $running = Money::add($running, $amount);
            }

            $items[] = $this->line($stage, $member, $basisAmount, $pctNormalized, $amount, $isAdj);
        }

        $stageTotal = '0.00';
        foreach ($items as $item) {
            $stageTotal = Money::add($stageTotal, $item['amount']);
        }

        return [
            'items' => $items,
            'stage_total' => $stageTotal,
            'rounding_adjustment' => $rounding,
        ];
    }

    /**
     * @param  Collection<int, DistributionStageMember>  $members
     * @return array{items: list<array<string, mixed>>, stage_total: string, rounding_adjustment: string}
     */
    private function allocateEqual(DistributionStage $stage, Collection $members, string $basisAmount): array
    {
        $count = (string) $members->count();
        $each = Money::divide($basisAmount, $count);
        $items = [];
        $running = '0.00';
        $lastIndex = $members->count() - 1;
        $rounding = '0.00';

        foreach ($members as $index => $member) {
            if ($index === $lastIndex) {
                $amount = Money::subtract($basisAmount, $running);
                $isAdj = Money::compare($amount, $each) !== 0;
                if ($isAdj) {
                    $rounding = Money::subtract($amount, $each);
                }
            } else {
                $amount = $each;
                $isAdj = false;
                $running = Money::add($running, $amount);
            }

            $items[] = $this->line($stage, $member, $basisAmount, null, $amount, $isAdj);
        }

        return [
            'items' => $items,
            'stage_total' => $basisAmount,
            'rounding_adjustment' => $rounding,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(
        DistributionStage $stage,
        DistributionStageMember $member,
        string $basisAmount,
        ?string $percentage,
        string $amount,
        bool $isRoundingAdjustment,
    ): array {
        return [
            'stage_sort_order' => (int) $stage->sort_order,
            'stage_key' => $stage->stage_key,
            'stage_name' => $stage->name,
            'line_type' => $stage->line_type,
            'calculation_basis' => $stage->calculation_basis->value,
            'basis_amount' => Money::normalize($basisAmount),
            'partner_id' => (int) $member->partner_id,
            'member_sort_order' => (int) $member->sort_order,
            'percentage' => $percentage,
            'amount' => Money::normalize($amount),
            'is_rounding_adjustment' => $isRoundingAdjustment,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{partner_id: int, total_amount: string}>
     */
    private function consolidateBeneficiaries(array $items): array
    {
        $totals = [];
        foreach ($items as $item) {
            $pid = (int) $item['partner_id'];
            $totals[$pid] = Money::add($totals[$pid] ?? '0.00', $item['amount']);
        }

        ksort($totals);
        $out = [];
        foreach ($totals as $partnerId => $total) {
            $out[] = [
                'partner_id' => $partnerId,
                'total_amount' => $total,
            ];
        }

        return $out;
    }
}
