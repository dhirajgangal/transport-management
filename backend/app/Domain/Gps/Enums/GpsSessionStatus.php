<?php

namespace App\Domain\Gps\Enums;

enum GpsSessionStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Stopped = 'stopped';

    public function acceptsLocations(): bool
    {
        return $this === self::Active;
    }
}
