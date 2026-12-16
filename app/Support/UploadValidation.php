<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;

class UploadValidation
{
    public const IMAGE_EXTENSIONS = 'jpg,jpeg,png,webp';

    public const ATTACHMENT_EXTENSIONS = 'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,csv,rtf,odt,ods,odp,zip';

    /** @var array<string, list<string>> */
    private const ALLOWED_MIME_MAP = [
        'jpg' => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/cdfv2', 'application/x-ole-storage', 'application/rtf', 'text/rtf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed'],
        'xls' => ['application/vnd.ms-excel', 'application/msexcel', 'application/vnd.ms-office', 'application/cdfv2', 'application/x-ole-storage'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/x-zip-compressed'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/mspowerpoint', 'application/vnd.ms-office', 'application/cdfv2', 'application/x-ole-storage'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/x-zip-compressed'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip', 'application/x-zip-compressed'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip', 'application/x-zip-compressed'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip', 'application/x-zip-compressed'],
        'rtf' => ['application/rtf', 'text/rtf', 'text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/comma-separated-values', 'application/vnd.ms-excel', 'inode/x-empty', 'application/x-empty'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'],
    ];

    /** @var list<string> */
    private const ZIP_BASED_EXTENSIONS = ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'zip'];

    /** @var list<string> */
    private const OLE2_BASED_EXTENSIONS = ['doc', 'xls', 'ppt'];

    /**
     * Validation rules for general document & image attachments.
     *
     * @return array<int, string|Closure>
     */
    public static function attachmentRules(int $maxKb = 3072, bool $nullable = false, string $invalidMessage = 'Format file lampiran tidak diizinkan.'): array
    {
        $rules = [];
        if ($nullable) {
            $rules[] = 'nullable';
        }
        $rules[] = 'file';
        $rules[] = "max:{$maxKb}";
        $rules[] = 'extensions:'.self::ATTACHMENT_EXTENSIONS;
        $rules[] = self::safeDocumentMimeRule($invalidMessage);

        return $rules;
    }

    /**
     * Validation rules for image-only upload fields.
     *
     * @return array<int, string>
     */
    public static function imageRules(int $maxKb = 3072, bool $nullable = false): array
    {
        $rules = [];
        if ($nullable) {
            $rules[] = 'nullable';
        }
        $rules[] = 'file';
        $rules[] = "max:{$maxKb}";
        $rules[] = 'extensions:'.self::IMAGE_EXTENSIONS;
        $rules[] = 'mimes:'.self::IMAGE_EXTENSIONS;

        return $rules;
    }

    /**
     * Validate actual MIME content against a per-extension allowlist so Office OOXML/OLE2
     * documents detected as `application/zip` or `application/vnd.ms-office` are accepted
     * while disguised executables or scripts remain blocked.
     */
    public static function safeDocumentMimeRule(string $invalidMessage = 'Format file lampiran tidak diizinkan.'): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($invalidMessage): void {
            if (! $value instanceof UploadedFile || ! $value->isValid()) {
                return;
            }

            $ext = strtolower(trim($value->getClientOriginalExtension()));
            $allowedMimes = self::ALLOWED_MIME_MAP[$ext] ?? null;
            if ($allowedMimes === null) {
                $fail($invalidMessage);

                return;
            }

            $detectedMime = strtolower(trim((string) $value->getMimeType()));
            if (in_array($detectedMime, $allowedMimes, true)) {
                return;
            }

            if ($detectedMime === 'application/octet-stream') {
                $head = self::readFileMagicHead($value);
                if (in_array($ext, self::ZIP_BASED_EXTENSIONS, true) && str_starts_with($head, "PK\x03\x04")) {
                    return;
                }
                if (in_array($ext, self::OLE2_BASED_EXTENSIONS, true) && str_starts_with($head, "\xD0\xCF\x11\xE0")) {
                    return;
                }
                if ($ext === 'doc' && str_starts_with(ltrim($head), '{\\rtf')) {
                    return;
                }
            }

            $fail($invalidMessage);
        };
    }

    public static function extensionForMime(?string $mime): string
    {
        return match (strtolower(trim((string) $mime))) {
            'image/jpeg', 'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'application/pdf', 'application/x-pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel', 'application/msexcel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.ms-powerpoint', 'application/mspowerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/vnd.oasis.opendocument.text' => 'odt',
            'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
            'application/vnd.oasis.opendocument.presentation' => 'odp',
            'application/rtf', 'text/rtf' => 'rtf',
            'text/csv', 'application/csv', 'text/comma-separated-values' => 'csv',
            'text/plain' => 'txt',
            'application/zip', 'application/x-zip-compressed', 'multipart/x-zip' => 'zip',
            default => '',
        };
    }

    private static function readFileMagicHead(UploadedFile $file): string
    {
        $path = $file->getRealPath() ?: $file->getPathname();
        if (! is_string($path) || $path === '' || ! is_readable($path)) {
            return '';
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }

        try {
            $bytes = fread($handle, 8);

            return is_string($bytes) ? $bytes : '';
        } finally {
            fclose($handle);
        }
    }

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
