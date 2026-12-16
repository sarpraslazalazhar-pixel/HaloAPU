<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlaConfig extends Model
{
    public const CANONICAL_PRIORITIES = [
        'Rendah',
        'Sedang',
        'Tinggi',
        'Urgen',
    ];

    public const PRIORITY_ALIASES = [
        'rendah' => 'Rendah',
        'low' => 'Rendah',
        'sedang' => 'Sedang',
        'normal' => 'Sedang',
        'medium' => 'Sedang',
        'tinggi' => 'Tinggi',
        'high' => 'Tinggi',
        'urgen' => 'Urgen',
        'urgent' => 'Urgen',
    ];

    public const DEFAULT_THRESHOLDS = [
        'respon' => [
            'Rendah' => 120,
            'Sedang' => 60,
            'Tinggi' => 30,
            'Urgen' => 15,
        ],
        'penyelesaian' => [
            'Rendah' => 1440,
            'Sedang' => 480,
            'Tinggi' => 240,
            'Urgen' => 120,
        ],
    ];

    protected $fillable = [
        'sub_unit_id',
        'priority',
        'jenis',
        'threshold_minutes',
    ];

    protected $casts = [
        'threshold_minutes' => 'integer',
    ];

    protected static array $thresholdCache = [];

    protected static function booted(): void
    {
        $clearCache = static function (): void {
            self::clearThresholdCache();
        };

        static::saved($clearCache);
        static::deleted($clearCache);
    }

    public static function clearThresholdCache(): void
    {
        self::$thresholdCache = [];
    }

    public function subUnit(): BelongsTo
    {
        return $this->belongsTo(SubUnit::class);
    }

    public function scopeGlobal($query)
    {
        return $query->whereNull('sub_unit_id');
    }

    public function scopeForSubUnit($query, int $subUnitId)
    {
        return $query->where('sub_unit_id', $subUnitId);
    }

    public static function tryNormalizePriority(?string $priority): ?string
    {
        $clean = strtolower(trim((string) $priority));
        if ($clean === '') {
            return null;
        }

        return self::PRIORITY_ALIASES[$clean] ?? null;
    }

    public static function normalizePriority(?string $priority, string $default = 'Sedang'): string
    {
        return self::tryNormalizePriority($priority) ?? $default;
    }

    /**
     * Build a Laravel validation rule array accepting canonical Indonesian priorities and English/legacy aliases.
     *
     * @return array<int, string|\Closure>
     */
    public static function priorityValidationRule(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            static function (string $attribute, mixed $value, \Closure $fail) use ($required): void {
                if (is_string($value) && ($required || trim($value) !== '') && self::tryNormalizePriority($value) === null) {
                    $fail('Prioritas tidak valid. Pilih Rendah, Sedang, Tinggi, atau Urgen.');
                }
            },
        ];
    }

    public static function getThreshold(?int $subUnitId, ?string $priority, string $jenis): int
    {
        $normalizedPriority = self::normalizePriority($priority);
        $cacheKey = ($subUnitId ?? 'global')."_{$normalizedPriority}_{$jenis}";

        if (array_key_exists($cacheKey, self::$thresholdCache)) {
            return self::$thresholdCache[$cacheKey];
        }

        if ($subUnitId) {
            $config = self::where('sub_unit_id', $subUnitId)
                ->where('priority', $normalizedPriority)
                ->where('jenis', $jenis)
                ->first();

            if ($config) {
                return self::$thresholdCache[$cacheKey] = $config->threshold_minutes;
            }
        }

        $global = self::whereNull('sub_unit_id')
            ->where('priority', $normalizedPriority)
            ->where('jenis', $jenis)
            ->first();

        if ($global) {
            return self::$thresholdCache[$cacheKey] = $global->threshold_minutes;
        }

        return self::$thresholdCache[$cacheKey] = self::DEFAULT_THRESHOLDS[$jenis][$normalizedPriority]
            ?? ($jenis === 'penyelesaian' ? 480 : 60);
    }
}
