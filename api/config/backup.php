<?php

return [
    // Folder the backups are written to. Point it at another drive or a synced folder in production.
    'path' => env('BACKUP_PATH', storage_path('backups')),
    // How many backups to keep; older ones are deleted after a successful run.
    'keep' => (int) env('BACKUP_KEEP', 14),
    // Full path of mysqldump (XAMPP: C:\xampp\mysql\bin\mysqldump.exe). Empty = "mysqldump" from PATH.
    'mysqldump' => env('BACKUP_MYSQLDUMP', ''),
    // Daily run time in the shop timezone.
    'time' => env('BACKUP_TIME', '02:00'),
    'enabled' => (bool) env('BACKUP_ENABLED', true),
];
