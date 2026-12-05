<?php

return [
    /*
    | GPS technical configuration. Mobile intervals are illustrative — not approved business defaults.
    | Retention duration remains pending commercial/privacy approval (B-GPS retention).
    */
    'enabled' => true,
    'consent_policy_version' => env('GPS_CONSENT_POLICY_VERSION', 'gps-consent-v1'),
    'max_batch_size' => (int) env('GPS_MAX_BATCH_SIZE', 100),
    'min_accuracy_meters' => (float) env('GPS_MIN_ACCURACY_METERS', 0),
    'max_accuracy_meters' => (float) env('GPS_MAX_ACCURACY_METERS', 5000),
    'max_point_age_hours' => (int) env('GPS_MAX_POINT_AGE_HOURS', 72),
    'max_future_skew_seconds' => (int) env('GPS_MAX_FUTURE_SKEW_SECONDS', 300),
    'stale_after_seconds' => (int) env('GPS_STALE_AFTER_SECONDS', 300),
    'moving_speed_mps' => (float) env('GPS_MOVING_SPEED_MPS', 1.5),
    // Technical quality limits for observed GPS distance only. Not an approved business rule.
    'distance' => [
        'max_accuracy_m' => (float) env('GPS_DISTANCE_MAX_ACCURACY_M', 50),
        'max_speed_mps' => (float) env('GPS_DISTANCE_MAX_SPEED_MPS', 55),
        'max_gap_seconds' => (int) env('GPS_DISTANCE_MAX_GAP_SECONDS', 600),
        'min_move_m' => (float) env('GPS_DISTANCE_MIN_MOVE_M', 10),
    ],
    'history_max_days' => (int) env('GPS_HISTORY_MAX_DAYS', 31),
    'history_page_size' => (int) env('GPS_HISTORY_PAGE_SIZE', 500),
    // null = retention purge disabled until policy approved; when set, purge older than N days.
    'retention_days' => env('GPS_RETENTION_DAYS') !== null ? (int) env('GPS_RETENTION_DAYS') : null,
    'retention_purge_enabled' => (bool) env('GPS_RETENTION_PURGE_ENABLED', false),
    'illustrative_mobile_intervals' => [
        'moving_seconds' => [15, 30],
        'stationary_seconds' => [60, 180],
    ],
    'broadcast' => [
        // Contracts exist; live WebSocket/Reverb is NOT claimed deployed in this environment.
        'enabled' => (bool) env('GPS_BROADCAST_ENABLED', false),
        'channel_prefix' => 'private-gps.company.',
        'coalesce_seconds' => (int) env('GPS_BROADCAST_COALESCE_SECONDS', 5),
    ],
    'sources' => ['driver_smartphone', 'dedicated_hardware'],
];
