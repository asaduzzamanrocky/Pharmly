<?php

return [
    // openFDA drug label API (US FDA, public domain CC0). Used ONLY by the monograph:import-openfda command and the admin button, never by the
    // storefront or the POS. An API key is optional (it raises the limits); keep it in .env.
    'openfda_url' => env('OPENFDA_URL', 'https://api.fda.gov/drug/label.json'),
    'openfda_key' => env('OPENFDA_API_KEY', ''),

    // Rate limiting: a pause between two requests (milliseconds) and the most generics one run may ask about. The published limits were not on the pages
    // that were read when this was built, so these are deliberately low.
    'delay_ms' => (int) env('OPENFDA_DELAY_MS', 1100),
    'max_per_run' => (int) env('OPENFDA_MAX_PER_RUN', 30),
    'timeout' => 10,
];
