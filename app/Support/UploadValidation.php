<?php

namespace App\Support;

class UploadValidation
{
    /**
     * Parse a PHP ini byte size string (e.g. "2M", "512K", "1G", "-1") into bytes.
     */
    public static function parseIniBytes(?string $value): int
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return 0;
        }

        if (! preg_match('/^(-?\d+)\s*([kmg])?$/i', $trimmed, $matches)) {
            return 0;
        }

        $number = (int) $matches[1];
        if ($number <= 0) {
            return PHP_INT_MAX;
        }

        $unit = strtolower($matches[2] ?? '');

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /**
     * Build a clear Indonesian message when PHP rejects an uploaded file before Laravel rules run.
     */
    public static function uploadedFailureMessage(int $maxMb = 3, ?string $uploadMaxIni = null): string
    {
        $rawIni = $uploadMaxIni ?? ini_get('upload_max_filesize');
        $limitStr = trim((string) ($rawIni !== false && $rawIni !== '' ? $rawIni : '2M'));

        if (self::parseIniBytes($limitStr) < ($maxMb * 1024 * 1024)) {
            return "File gagal diunggah karena batas server PHP (upload_max_filesize = {$limitStr}) lebih kecil dari batas {$maxMb} MB. Naikkan upload_max_filesize dan post_max_size di cPanel (MultiPHP INI Editor / .user.ini).";
        }

        return "File gagal diunggah ke server. Pastikan ukuran file maksimal {$maxMb} MB dan coba lagi.";
    }

    /**
     * Standard Indonesian validation messages for uploaded file fields.
     *
     * @return array<string, string>
     */
    public static function messages(string $field, int $maxMb = 3, ?int $maxFiles = null, ?string $uploadMaxIni = null): array
    {
        $messages = [
            "{$field}.uploaded" => self::uploadedFailureMessage($maxMb, $uploadMaxIni),
            "{$field}.file" => 'Berkas lampiran tidak valid.',
            "{$field}.max" => "Ukuran file lampiran maksimal {$maxMb} MB.",
            "{$field}.mimes" => 'Format file lampiran tidak diizinkan.',
            "{$field}.extensions" => 'Format file lampiran tidak diizinkan.',
        ];

        if ($maxFiles !== null) {
            $parent = preg_replace('/\.\*$/', '', $field);
            if (is_string($parent) && $parent !== '' && $parent !== $field) {
                $messages["{$parent}.max"] = "Maksimal hanya {$maxFiles} lampiran.";
            }
        }

        return $messages;
    }
}
