<?php

namespace App\Domain\Gps\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Minimal private-channel GPS update. Requires configured broadcaster to deliver.
 */
class VehicleLocationUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly int $companyId,
        public readonly int $vehicleId,
        public readonly int $sessionId,
        public readonly string $latitude,
        public readonly string $longitude,
        public readonly string $recordedAt,
        public readonly string $trackingStatus,
        public readonly string $source,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('gps.company.'.$this->companyId.'.vehicle.'.$this->vehicleId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'gps.location.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'vehicle_id' => $this->vehicleId,
            'session_id' => $this->sessionId,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'recorded_at' => $this->recordedAt,
            'tracking_status' => $this->trackingStatus,
            'source' => $this->source,
        ];
    }
}
