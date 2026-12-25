<?php

/*
 * The read-only API for connected programs (T7): routes/api.php, keys made on
 * the « Connexions API » page. Documented in resources/openapi/v1.json.
 */
return [
    // Calls a minute, for each key.
    'calls_per_minute' => 120,

    // With the public demo's key, shown to everyone: for each visitor.
    'demo_calls_per_minute' => 30,

    // Wrong keys a minute from one address before it is told to wait.
    'wrong_keys_per_minute' => 20,

    // A key lasts this many months unless the Administrateur says otherwise, and at most max_months.
    'months' => 12,
    'max_months' => 24,

    // Working keys a company may have at the same time.
    'max_keys' => 20,

    // The Administrateur is reminded this many days before a key expires.
    'expiry_reminder_days' => 30,
];
