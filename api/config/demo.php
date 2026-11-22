<?php

/*
| Client demo mode (docs/demo-windows.md). A HARD switch: DEMO_MODE=true in the demo's own env file only.
|
| In demo mode the app uses fake drivers only, sends nothing outside this PC, refuses real phone numbers, prescription uploads and real-data
| imports, and the demo commands refuse to run unless the database name ends in "_demo" (so they can never touch the development database).
*/
return [
    'enabled' => (bool) env('DEMO_MODE', false),

    // Hour of the day (shop timezone) of the nightly reset. -1 = no nightly reset.
    'reset_hour' => (int) env('DEMO_RESET_HOUR', 4),

    // Where `demo:seed` writes (and reuses) the generated logins. An untracked file in deploy/demo/.
    'credentials_file' => env('DEMO_CREDENTIALS_FILE', base_path('../deploy/demo/demo-logins.txt')),
];
