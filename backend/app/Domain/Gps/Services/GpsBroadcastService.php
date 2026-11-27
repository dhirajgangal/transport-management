<?php

namespace App\Domain\Gps\Services;

use App\Domain\Gps\Events\VehicleLocationUpdated;
use App\Domain\Gps\Models\GpsLocationPoint;
use App\Domain\Gps\Models\GpsTrackingSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/**
 * Broadcast contracts only. Live WebSocket/Reverb is NOT claimed deployed unless configured.
 */
final class GpsBroadcastService
{
    public function dispatchVehicleLocation(GpsTrackingSession $session, GpsLocationPoint $point): void
    {
        if (! config('gps.broadcast.enabled')) {
            return;
        }

        $coalesce = max(1, (int) config('gps.broadcast.coalesce_seconds', 5));
        $key = sprintf('gps:bcast:%d:%d', $session->company_id, $session->vehicle_id);
        $last = Cache::get($key);
        if (is_int($last) && (time() - $last) < $coalesce) {
            return;
        }
        Cache::put($key, time(), $coalesce);

        Event::dispatch(new VehicleLocationUpdated(
            companyId: (int) $session->company_id,
            vehicleId: (int) $session->vehicle_id,
            sessionId: (int) $session->id,
            latitude: (string) $point->latitude,
            longitude: (string) $point->longitude,
            recordedAt: $point->recorded_at?->toIso8601String() ?? now()->toIso8601String(),
            trackingStatus: (string) ($point->meta['tracking_status'] ?? 'unknown'),
            source: (string) $point->source,
        ));
    }
}
