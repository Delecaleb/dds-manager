<?php

/*
| Front Desk Agent API — the phone agent's own backend. Not shared with config/developer_api.php:
| changing one API's limits or shapes must never change the other's.
*/
return [

    // Every agent key starts with this, so a leaked key is easy to recognise in logs and scanners.
    'key_prefix' => 'dda_',

    'default_rate_limit' => (int) env('AGENT_API_RATE_LIMIT', 60),

    // A verified caller may ask about their own appointments for this long (minutes).
    'verification_ttl_minutes' => 15,

    // The most upcoming appointments read back to a caller.
    'max_appointments' => 5,

    // How far ahead "upcoming" looks.
    'appointment_horizon_days' => 365,

    // Failed identity checks (no match / ambiguous) allowed per key per minute, to stop guessing.
    'verify_failures_per_minute' => 10,
];
