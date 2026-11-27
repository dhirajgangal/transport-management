<?php

namespace App\Domain\Gps\Enums;

enum GpsTrackingStatus: string
{
    case Moving = 'moving';
    case Stationary = 'stationary';
    case LocationStale = 'location_stale';
    case TrackingPaused = 'tracking_paused';
    case TrackingStopped = 'tracking_stopped';
    case PermissionUnavailable = 'permission_unavailable';
    case Unknown = 'unknown';
}
