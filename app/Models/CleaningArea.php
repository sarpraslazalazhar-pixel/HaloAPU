<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CleaningArea extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'parent_id',
        'qr_token',
        'code',
        'name',
        'floor_or_building',
        'description',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $area) {
            if (empty($area->qr_token)) {
                $area->qr_token = (string) Str::uuid();
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(CleaningSchedule::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(CleaningLog::class);
    }

    public function latestCompletedLog(): HasOne
    {
        return $this->hasOne(CleaningLog::class)
            ->whereIn('status', [CleaningLog::STATUS_ON_TIME, CleaningLog::STATUS_LATE])
            ->latestOfMany('completed_at');
    }

    public function regenerateQrToken(): string
    {
        $this->qr_token = (string) Str::uuid();
        $this->save();

        return $this->qr_token;
    }

    /** @return array<int, int> ID area ini beserta seluruh turunannya (anti-siklus). */
    public function descendantIds(): array
    {
        $ids = [];
        $frontier = [$this->id];

        while ($frontier) {
            $children = self::withTrashed()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $children = array_values(array_diff($children, $ids, [$this->id]));
            $ids = array_merge($ids, $children);
            $frontier = $children;
        }

        return $ids;
    }

    public function getFullNameAttribute(): string
    {
        return $this->parent ? $this->parent->name.' › '.$this->name : $this->name;
    }
}
