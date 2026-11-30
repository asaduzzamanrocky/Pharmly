<?php

return [
    // Open-licence bulk fetch (php artisan images:fetch-open, Admin only). Only the two official APIs below are ever called.
    'fetch' => [
        // Wikimedia's User-Agent policy asks for contact details (a website or an e-mail address). Set it here or in Admin > Inventory > Picture review.
        // Nothing is sent until one is set.
        'contact' => env('IMAGES_FETCH_CONTACT', ''),
        'client' => 'open-licence-image-fetch/1.0',
        'commons_api' => 'https://commons.wikimedia.org/w/api.php',
        'commons_download_hosts' => ['upload.wikimedia.org', 'thumb.wikimedia.org'],     // originals and standard-size thumbnails (both seen in API answers)
        'dailymed_api' => 'https://dailymed.nlm.nih.gov/dailymed/services/v2',
        'dailymed_download_hosts' => ['dailymed.nlm.nih.gov'],
        // One request at a time, at least this far apart (Wikimedia asks unauthenticated clients to stay serial and below 5 a second).
        'delay_ms' => (int) env('IMAGES_FETCH_DELAY_MS', 1100),
        'max_download_mb' => 15,
        'thumb_width' => 1280,             // one of Wikimedia's standard thumbnail widths
        'max_generics_cli' => 100,
        'max_generics_web' => 3,
        'candidates_per_query' => 10,
    ],

    // One-click ZIP import (Admin only). PHP's upload_max_filesize / post_max_size must allow max_zip_mb (docs/setup.md).
    'zip' => [
        'max_zip_mb' => (int) env('IMAGES_ZIP_MAX_MB', 100),
        'max_entries' => 500,
        'max_file_mb' => 15,
        'max_total_mb' => 400,             // unpacked: protects against a "zip bomb"
        'min_side' => 300,                 // pixels, the shorter side
    ],
];
