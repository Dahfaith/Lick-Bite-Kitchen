<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Environment-Driven Hostname Configuration
    |--------------------------------------------------------------------------
    |
    | Never hardcode production domains. Both storefronts share one Laravel
    | application and resolve their active business context from these hosts.
    |
    */

    'scheme' => env('APP_SCHEME', 'http'),

    'main_domain' => env('APP_MAIN_DOMAIN', 'lickandbite.test'),

    'jersey_domain' => env('APP_JERSEY_SUBDOMAIN', 'jerseys.lickandbite.test'),

    /*
    |--------------------------------------------------------------------------
    | Operational Thresholds
    |--------------------------------------------------------------------------
    */

    'paystack_reservation_ttl_minutes' => (int) env('PAYSTACK_RESERVATION_TTL_MINUTES', 15),

    'offline_confirmation_deadline_hours' => (int) env('OFFLINE_CONFIRMATION_DEADLINE_HOURS', 24),

    'stale_gps_threshold_seconds' => (int) env('STALE_GPS_THRESHOLD_SECONDS', 90),
];
