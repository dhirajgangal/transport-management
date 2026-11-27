<?php

namespace App\Domain\Gps\Services;

use App\Domain\Gps\Enums\GpsSessionStatus;
use App\Domain\Gps\Enums\GpsTrackingStatus;
use App\Domain\Gps\Models\GpsTrackingSession;
use App\Domain\Gps\Models\GpsVehicleLatestLocation;
use Illuminate\Support\Carbon;

final class GpsTrackingStatusResolver
{
    public function resolve(
        ?GpsVehicleLatestLocation $latest,
        ?GpsTrackingSession $session = null,
    ): GpsTrackingStatus {
        if ($session === null && $latest?->session_id) {
            $session = GpsTrackingSession::query()->find($latest->session_id);
        }

        if ($session !== null) {
            if ($session->status === GpsSessionStatus::Paused) {
                return GpsTrackingStatus::TrackingPaused;
            }
            if ($session->status === GpsSessionStatus::Stopped) {
                return GpsTrackingStatus::TrackingStopped;
            }
        }

        if ($latest === null) {
            return GpsTrackingStatus::Unknown;
        }

        $staleAfter = (int) config('gps.stale_after_seconds', 300);
        $recordedAt = $latest->recorded_at instanceof Carbon
            ? $latest->recorded_at
            : Carbon::parse((string) $latest->recorded_at);

        if ($recordedAt->diffInSeconds(now(), false) > $staleAfter) {
            return GpsTrackingStatus::LocationStale;
        }

        $speed = $latest->speed_mps;
        if ($speed !== null) {
            $threshold = (float) config('gps.moving_speed_mps', 1.5);
            if ((float) $speed >= $threshold) {
                return GpsTrackingStatus::Moving;
            }

            return GpsTrackingStatus::Stationary;
        }

        return GpsTrackingStatus::Unknown;
    }
}
