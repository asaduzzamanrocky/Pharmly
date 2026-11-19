<?php

return [
    /*
    | Daily heartbeat (php artisan pharmaflow:heartbeat). OFF unless a URL is set: nothing is ever sent anywhere by default.
    | It sends one small JSON document (version, last sale time, last backup time, disk space, queue state): no names, phones, prescriptions or amounts.
    | Use a "dead man's switch" service (it alerts you when the heartbeat STOPS arriving) or your own endpoint.
    */
    'heartbeat_url' => env('HEARTBEAT_URL'),
    'heartbeat_time' => env('HEARTBEAT_TIME', '06:00'),
    'heartbeat_timeout_seconds' => 10,

    // A worker / scheduler that has not reported for this many seconds is "stale".
    'stale_after_seconds' => 300,

    // Backups older than this many hours are a problem (preflight and the heartbeat report it).
    'backup_max_age_hours' => 24,

    // Free disk space below this percentage is reported.
    'disk_min_free_percent' => 10,
];
