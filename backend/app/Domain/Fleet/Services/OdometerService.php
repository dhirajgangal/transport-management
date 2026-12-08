<?php

namespace App\Domain\Fleet\Services;

use App\Domain\Fleet\Enums\OdometerSource;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehicleOdometerLog;
use App\Domain\Shared\Exceptions\CodedInvalidArgumentException;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Chronological neighbor validation for odometer readings (ADR-018 / Phase 3).
 */
final class OdometerService
{
    public function record(
        Vehicle $vehicle,
        string $reading,
        CarbonInterface $recordedAt,
        OdometerSource $source,
        ?User $actor = null,
        ?Model $sourceRef = null,
        bool $isCorrection = false,
        ?string $correctionReason = null,
    ): VehicleOdometerLog {
        $normalized = number_format((float) $reading, 1, '.', '');

        if ((float) $normalized < 0) {
            throw new InvalidArgumentException('Odometer reading cannot be negative.');
        }

        if ($isCorrection && ($correctionReason === null || trim($correctionReason) === '')) {
            throw new InvalidArgumentException('Odometer correction reason is required.');
        }

        return DB::transaction(function () use (
            $vehicle,
            $normalized,
            $recordedAt,
            $source,
            $actor,
            $sourceRef,
            $isCorrection,
            $correctionReason,
        ) {
            $locked = Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            $previous = VehicleOdometerLog::query()
                ->where('vehicle_id', $locked->id)
                ->where('recorded_at', '<=', $recordedAt->utc())
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $next = VehicleOdometerLog::query()
                ->where('vehicle_id', $locked->id)
                ->where('recorded_at', '>', $recordedAt->utc())
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $isCorrection) {
                if ($previous !== null && (float) $normalized < (float) $previous->reading) {
                    throw new CodedInvalidArgumentException(
                        'odometer_too_low',
                        'Odometer reading cannot be less than the previous chronological reading.',
                    );
                }

                if ($next !== null && (float) $normalized > (float) $next->reading) {
                    throw new CodedInvalidArgumentException(
                        'odometer_too_high',
                        'Odometer reading cannot exceed the next chronological reading.',
                    );
                }
            }

            $log = new VehicleOdometerLog([
                'company_id' => $locked->company_id,
                'vehicle_id' => $locked->id,
                'reading' => $normalized,
                'previous_reading' => $previous !== null ? $previous->reading : $locked->current_odometer,
                'recorded_at' => $recordedAt->utc(),
                'source' => $isCorrection ? OdometerSource::Correction : $source,
                'is_correction' => $isCorrection,
                'correction_reason' => $correctionReason,
                'created_by' => $actor?->id,
            ]);

            if ($sourceRef !== null) {
                $log->source_ref_type = $sourceRef::class;
                $log->source_ref_id = $sourceRef->getKey();
            }

            $log->save();

            $latest = VehicleOdometerLog::query()
                ->where('vehicle_id', $locked->id)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            if ($latest && $latest->id === $log->id) {
                $locked->forceFill(['current_odometer' => $normalized])->save();
            }

            return $log;
        });
    }
}
