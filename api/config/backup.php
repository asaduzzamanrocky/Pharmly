<?php

return [
    // Folder the backups are written to. Point it at another drive or a synced folder in production.
    'path' => env('BACKUP_PATH', storage_path('backups')),
    // How many backups to keep; older ones are deleted after a successful run.
    'keep' => (int) env('BACKUP_KEEP', 14),
    // Tiered retention used by backup:prune (a dry run unless --apply): the newest backup of each of the latest N days, weeks and months.
    'retention' => [
        'daily' => (int) env('BACKUP_KEEP_DAILY', 7),
        'weekly' => (int) env('BACKUP_KEEP_WEEKLY', 4),
        'monthly' => (int) env('BACKUP_KEEP_MONTHLY', 3),
    ],
    // Full path of mysqldump (XAMPP: C:\xampp\mysql\bin\mysqldump.exe). Empty = "mysqldump" from PATH.
    'mysqldump' => env('BACKUP_MYSQLDUMP', ''),
    // backup:verify restores into a throwaway database: the mysql client's path, and (optionally) another account that may create and drop
    // pharmaflow_verify_* databases (empty: the app's own database account).
    'mysql' => env('BACKUP_MYSQL', ''),
    'verify_user' => env('BACKUP_VERIFY_USER', ''),
    'verify_password' => env('BACKUP_VERIFY_PASSWORD', ''),
    // Daily run time in the shop timezone.
    'time' => env('BACKUP_TIME', '02:00'),
    'enabled' => (bool) env('BACKUP_ENABLED', true),
];
