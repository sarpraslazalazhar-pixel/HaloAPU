<?php

namespace App\Services;

use App\Models\FormField;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class FormFieldDateValidator
{
    /**
     * Validate all visible & non-empty `tanggal` fields in a form submission payload.
     *
     * @param  iterable<int|string, FormField>  $formFields
     * @param  array<string, mixed>  $formData
     *
     * @throws ValidationException
     */
    public static function validate(
        iterable $formFields,
        array $formData,
        ?Carbon $referenceDate = null,
        string $errorPrefix = 'form_data.',
        bool $isEdit = false,
    ): void {
        self::validateAndNormalize($formFields, $formData, $referenceDate, $errorPrefix, $isEdit);
    }

    /**
     * Validate all visible `tanggal` fields and return `form_data` with dates normalized to `Y-m-d`.
     *
     * @param  iterable<int|string, FormField>  $formFields
     * @param  array<string, mixed>  $formData
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validateAndNormalize(
        iterable $formFields,
        array $formData,
        ?Carbon $referenceDate = null,
        string $errorPrefix = 'form_data.',
        bool $isEdit = false,
    ): array {
        $errors = [];
        $normalizedData = $formData;

        foreach ($formFields as $field) {
            if ($field->tipe_field !== 'tanggal' || $field->isUpload() || $field->tipe_field === 'info_peraturan') {
                continue;
            }

            if (! self::isFieldVisible($field, $formData)) {
                continue;
            }

            $key = (string) $field->id;
            $hasKey = array_key_exists($key, $formData);
            $value = $hasKey ? $formData[$key] : null;

            $result = self::validateAndNormalizeValue($field, $value, $referenceDate, $isEdit);
            if ($result['error'] !== null) {
                $errors[$errorPrefix.$key] = $result['error'];
                continue;
            }

            if ($hasKey && $result['normalized'] !== null) {
                $normalizedData[$key] = $result['normalized'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalizedData;
    }

    /**
     * Normalize a valid strict date string (`Y-m-d`, `d/m/Y`, `d-m-Y`) to canonical `Y-m-d`.
     */
    public static function normalizeDateValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        return self::parseStrictDate($trimmed, $timezone)?->format('Y-m-d');
    }

    /**
     * Validate a single `tanggal` field value against minimum date and optional submission-month cap.
     */
    public static function validateValue(
        FormField $field,
        mixed $value,
        ?Carbon $referenceDate = null,
        bool $isEdit = false,
    ): ?string {
        return self::validateAndNormalizeValue($field, $value, $referenceDate, $isEdit)['error'];
    }

    /**
     * Validate and normalize a single `tanggal` field value to canonical `Y-m-d`.
     *
     * @return array{error: ?string, normalized: ?string}
     */
    public static function validateAndNormalizeValue(
        FormField $field,
        mixed $value,
        ?Carbon $referenceDate = null,
        bool $isEdit = false,
    ): array {
        if ($field->tipe_field !== 'tanggal') {
            return ['error' => null, 'normalized' => is_string($value) ? $value : null];
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return ['error' => null, 'normalized' => null];
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        if (! is_string($value)) {
            return [
                'error' => "Format tanggal pada field \"{$field->label}\" tidak valid.",
                'normalized' => null,
            ];
        }

        $parsedDay = self::parseStrictDate(trim($value), $timezone);
        if (! $parsedDay) {
            return [
                'error' => "Format tanggal pada field \"{$field->label}\" tidak valid.",
                'normalized' => null,
            ];
        }

        $minDay = ($referenceDate ? $referenceDate->copy() : now())
            ->timezone($timezone)
            ->startOfDay();

        if (! $field->allowsPastDates() && $parsedDay->lt($minDay)) {
            $minFormatted = self::formatIndonesianDate($minDay);

            return [
                'error' => $isEdit
                    ? "Tanggal pada field \"{$field->label}\" tidak boleh sebelum tanggal pengajuan tiket ({$minFormatted})."
                    : "Tanggal pada field \"{$field->label}\" tidak boleh sebelum hari ini ({$minFormatted}).",
                'normalized' => null,
            ];
        }

        if ($field->isRestrictedToSubmissionMonth()) {
            $maxDay = $minDay->copy()->endOfMonth()->startOfDay();

            if ($parsedDay->gt($maxDay)) {
                $maxFormatted = self::formatIndonesianDate($maxDay);

                return [
                    'error' => "Tanggal pada field \"{$field->label}\" tidak boleh melewati akhir bulan pengajuan ({$maxFormatted}).",
                    'normalized' => null,
                ];
            }
        }

        return [
            'error' => null,
            'normalized' => $parsedDay->format('Y-m-d'),
        ];
    }

    private static function parseStrictDate(string $raw, string $timezone): ?Carbon
    {
        $year = null;
        $month = null;
        $day = null;

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
        } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $raw, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
        } elseif (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $raw, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
        } else {
            return null;
        }

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return Carbon::create($year, $month, $day, 0, 0, 0, $timezone)->startOfDay();
    }

    private static function formatIndonesianDate(Carbon $day): string
    {
        return $day->copy()->locale('id')->translatedFormat('d M Y');
    }

    /**
     * @param  array<string, mixed>  $formData
     */
    public static function isFieldVisible(FormField $field, array $formData): bool
    {
        if (! $field->parent_field_id) {
            return true;
        }

        $parentValue = $formData[(string) $field->parent_field_id] ?? null;
        if ($parentValue === null) {
            return false;
        }

        $normalize = static fn (mixed $v): string => rtrim(strtolower(trim((string) $v)), ': ');
        $trigger = $normalize($field->trigger_value);

        if (is_array($parentValue)) {
            return collect($parentValue)->contains(
                static fn ($item): bool => is_scalar($item) && $normalize($item) === $trigger
            );
        }

        return is_scalar($parentValue) && $normalize($parentValue) === $trigger;
    }
}
