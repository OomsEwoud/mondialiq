<?php

return [
    // Explicit pairs prevent accidental league/season cross products.
    'competitions' => env('API_FOOTBALL_COMPETITIONS'),
    'ml_competitions' => env('ML_FOOTBALL_COMPETITIONS', ''),
    'market_sync_enabled' => env('API_FOOTBALL_MARKET_SYNC_ENABLED', false),
    'live_sync_enabled' => env('API_FOOTBALL_LIVE_SYNC_ENABLED', true),
    'quota' => [
        'profile' => (int) env('API_FOOTBALL_DAILY_LIMIT', 7500),
        'unknown_cap' => (int) env('API_FOOTBALL_UNKNOWN_CAP', 60),
        'warning_percent' => env('API_FOOTBALL_QUOTA_WARNING_PERCENT', 25),
        'critical_percent' => env('API_FOOTBALL_QUOTA_CRITICAL_PERCENT', 10),
        'reserve' => env('API_FOOTBALL_QUOTA_RESERVE', 500),
        'minute_reserve' => env('API_FOOTBALL_MINUTE_RESERVE', 2),
    ],
];
