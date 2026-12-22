<?php

return [
    // Waktu mengikuti `app.timezone` (Asia/Jakarta), dicatat hingga detik.

    // Disk 'local' berakar di storage/app/private (lihat config/filesystems.php).
    'storage_disk' => env('CLEANING_STORAGE_DISK', 'local'),
    'storage_dir' => 'cleaning',

    'photo_max_kb' => (int) env('CLEANING_PHOTO_MAX_KB', 5120),
    'photo_retention_days' => (int) env('CLEANING_PHOTO_RETENTION_DAYS', 90),

    // Konversi AVIF opsional di server; otomatis fallback ke WebP bila GD tidak mendukung.
    'convert_to_avif' => (bool) env('CLEANING_CONVERT_TO_AVIF', false),
    'avif_quality' => (int) env('CLEANING_AVIF_QUALITY', 65),

    // Toleransi jam perangkat OB untuk submit offline.
    'offline_future_tolerance_seconds' => 120,
    'offline_max_age_hours' => 24,
];
