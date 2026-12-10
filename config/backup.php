<?php

return [
    // Disk Laravel tujuan backup. Default "local" = storage/app/private/backups.
    'disk' => env('BACKUP_DISK', 'local'),
    'directory' => env('BACKUP_DIRECTORY', 'backups'),
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),

    // Salinan offsite lewat rclone, misalnya "gdrive-crypt:ledger-backups".
    // Kosongkan kalau belum dipakai.
    'rclone_remote' => env('BACKUP_RCLONE_REMOTE'),
    'rclone_binary' => env('BACKUP_RCLONE_BINARY', 'rclone'),
    'mysqldump_binary' => env('BACKUP_MYSQLDUMP_BINARY', 'mysqldump'),

    // Health check menandai "basi" kalau backup terakhir lebih tua dari ini.
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 30),
];
