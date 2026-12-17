<?php

namespace App\Services;

use App\Models\FormField;
use App\Models\SubUnit;
use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

class TicketSlaSchedule
{
    public static function inputs(SubUnit $subUnit, iterable $fields, array $formData): ?array
    {
        $byId = self::fieldsOf($subUnit, $fields);

        $input = static fn (FormField $field): array => self::fieldInput($field, $formData);
        $mapped = static function ($id, string $type) use ($byId, $input): ?array {
            $field = $byId[$id] ?? null;

            return $field?->tipe_field === $type ? $input($field) : null;
        };

        $startTime = $endTime = null;
        if ($subUnit->is_monitored) {
            $resolvedEndDateId = BookingService::resolveEndDateFieldId($subUnit, $fields, $formData);

            if ($subUnit->monitor_date_field_id) {
                $start = $mapped($subUnit->monitor_date_field_id, 'tanggal');
                $end = $mapped($resolvedEndDateId, 'tanggal');
                $startTime = $mapped($subUnit->monitor_start_field_id, 'waktu');
                $endTime = $mapped($subUnit->monitor_end_field_id, 'waktu');

                if ($start && (! $end || ! self::filled($end)) && $startTime && $endTime) {
                    $end = $start;
                    if (! self::filled($startTime) || ! self::filled($endTime)) {
                        $end['value'] = null;
                    }
                }
            } elseif ($resolvedEndDateId === null) {
                $start = $mapped($subUnit->monitor_start_field_id, 'datetime');
                $end = $mapped($subUnit->monitor_end_field_id, 'datetime');
            }

            if (isset($start, $end)) {
                return compact('start', 'end', 'startTime', 'endTime');
            }
        }

        $starts = $ends = [];
        foreach ($byId as $field) {
            if (! in_array($field->tipe_field, ['tanggal', 'datetime'], true)) {
                continue;
            }

            $label = self::normalize($field->label);
            if (in_array($label, ['tanggal awal', 'tanggal mulai'], true)) {
                $starts[] = $field;
            } elseif (in_array($label, ['tanggal akhir', 'tanggal selesai'], true)) {
                $ends[] = $field;
            }
        }

        if (count($starts) !== 1 || count($ends) !== 1) {
            return null;
        }

        return ['start' => $input($starts[0]), 'end' => $input($ends[0]), 'startTime' => null, 'endTime' => null];
    }

    /**
     * Input tanggal yang memperpanjang SLA penyelesaian (field bertanda, milik subunit, bertipe tanggal).
     */
    public static function extensionInput(SubUnit $subUnit, iterable $fields, array $formData): ?array
    {
        foreach (self::fieldsOf($subUnit, $fields) as $field) {
            if ($field->extends_resolution_sla && $field->tipe_field === 'tanggal') {
                return self::fieldInput($field, $formData);
            }
        }

        return null;
    }

    /**
     * Tanggal perpanjangan sampai 23:59:59 zona aplikasi; kosong/tersembunyi → null.
     */
    public static function extensionDeadline(?array $input): ?Carbon
    {
        if (! self::filled($input)) {
            return null;
        }

        return self::bound($input, null, '23:59:59', new DateTimeZone(config('app.timezone')));
    }

    /** @return array{start: Carbon, end: Carbon}|null */
    public static function window(?array $inputs): ?array
    {
        if (! self::filled($inputs['start'] ?? null) || ! self::filled($inputs['end'] ?? null)) {
            return null;
        }

        $timezone = new DateTimeZone(config('app.timezone'));
        $start = self::bound($inputs['start'], $inputs['startTime'] ?? null, '00:00:00', $timezone);
        $end = self::bound($inputs['end'], $inputs['endTime'] ?? null, '23:59:59', $timezone);

        if ($end->toDateString() < $start->toDateString()) {
            throw ValidationException::withMessages([
                'form_data.'.$inputs['end']['id'] => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            ]);
        }
        if ($end->lte($start)) {
            throw ValidationException::withMessages([
                'form_data.'.($inputs['endTime']['id'] ?? $inputs['end']['id']) => 'Waktu selesai harus lebih besar dari waktu mulai.',
            ]);
        }

        return compact('start', 'end');
    }

    /** @return array<int, FormField> */
    private static function fieldsOf(SubUnit $subUnit, iterable $fields): array
    {
        $byId = [];
        foreach ($fields as $field) {
            if ((int) $field->sub_unit_id === (int) $subUnit->id) {
                $byId[$field->id] = $field;
            }
        }

        return $byId;
    }

    private static function normalize($value): string
    {
        return rtrim(strtolower(trim((string) $value)), ': ');
    }

    /** Baca {id,type,value}; nilai dikosongkan bila field anak tidak terlihat (pemicu tak cocok). */
    private static function fieldInput(FormField $field, array $formData): array
    {
        $value = $formData[$field->id] ?? null;
        if ($field->parent_field_id) {
            $parent = $formData[$field->parent_field_id] ?? null;
            $trigger = self::normalize($field->trigger_value);
            $visible = false;
            foreach ((array) $parent as $option) {
                if (is_scalar($option) && self::normalize($option) === $trigger) {
                    $visible = true;
                    break;
                }
            }
            if (! $visible) {
                $value = null;
            }
        }

        return ['id' => $field->id, 'type' => $field->tipe_field, 'value' => $value];
    }

    private static function filled(?array $input): bool
    {
        $value = $input['value'] ?? null;
        if (is_string($value)) {
            return trim($value) !== '';
        }

        return $value !== null && $value !== '';
    }

    private static function bound(array $date, ?array $time, string $defaultTime, DateTimeZone $timezone): Carbon
    {
        if ($date['type'] === 'datetime') {
            return self::parse($date, ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'], $timezone);
        }

        $day = self::parse($date, ['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'd/m/Y', 'd-m-Y'], $timezone);
        $clock = self::filled($time) ? self::parse($time, ['H:i', 'H:i:s'], $timezone)->format('H:i:s') : $defaultTime;

        return self::parse([
            'id' => $time['id'] ?? $date['id'],
            'value' => $day->toDateString().' '.$clock,
        ], ['Y-m-d H:i:s'], $timezone);
    }

    private static function parse(array $input, array $formats, DateTimeZone $timezone): Carbon
    {
        $value = $input['value'];
        if (is_string($value) && ! str_contains($value, "\0")) {
            $trimmed = trim($value);
            foreach ($formats as $format) {
                $parsed = DateTimeImmutable::createFromFormat('!'.$format, $trimmed, $timezone);
                if ($parsed && $parsed->format($format) === $trimmed) {
                    return Carbon::instance($parsed);
                }
            }
        }

        throw ValidationException::withMessages([
            'form_data.'.$input['id'] => 'Format tanggal atau waktu SLA tidak valid.',
        ]);
    }
}
