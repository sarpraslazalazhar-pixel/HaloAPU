<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class WebUpdate extends Model
{
    public const TARGET_ALL = 'all';

    public const TARGET_ADMINS = 'admins';

    public const TARGET_USERS = 'users';

    public const TARGET_AUDIENCES = [
        self::TARGET_ALL,
        self::TARGET_ADMINS,
        self::TARGET_USERS,
    ];

    public const CATEGORY_NEW = 'new';

    public const CATEGORY_IMPROVED = 'improved';

    public const CATEGORY_FIXED = 'fixed';

    public const FEATURE_CATEGORIES = [
        self::CATEGORY_NEW,
        self::CATEGORY_IMPROVED,
        self::CATEGORY_FIXED,
    ];

    protected $attributes = [
        'target_audience' => self::TARGET_ALL,
        'show_popup' => true,
        'is_published' => true,
    ];

    protected $fillable = [
        'version',
        'title',
        'summary',
        'features',
        'image_path',
        'target_audience',
        'show_popup',
        'is_published',
        'published_at',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'show_popup' => 'boolean',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static function (): void {
            self::clearPublishedCache();
        });

        static::deleted(static function (): void {
            self::clearPublishedCache();
        });
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(WebUpdateRead::class, 'web_update_id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderByDesc('published_at')->orderByDesc('id');
    }

    public static function normalizeTargetAudience(?string $audience): string
    {
        $normalized = strtolower(trim((string) $audience));

        return in_array($normalized, self::TARGET_AUDIENCES, true)
            ? $normalized
            : self::TARGET_ALL;
    }

    /**
     * @return list<string>
     */
    public static function allowedTargetsForPortal(string $portal): array
    {
        return $portal === 'admin'
            ? [self::TARGET_ALL, self::TARGET_ADMINS]
            : [self::TARGET_ALL, self::TARGET_USERS];
    }

    public static function publishedCacheKey(string $portal): string
    {
        return "web_updates_published:{$portal}";
    }

    public static function clearPublishedCache(): void
    {
        Cache::forget(self::publishedCacheKey('admin'));
        Cache::forget(self::publishedCacheKey('user'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function publishedForPortal(string $portal): array
    {
        $normalizedPortal = $portal === 'admin' ? 'admin' : 'user';

        return Cache::remember(
            self::publishedCacheKey($normalizedPortal),
            300,
            function () use ($normalizedPortal): array {
                return self::query()
                    ->published()
                    ->whereIn('target_audience', self::allowedTargetsForPortal($normalizedPortal))
                    ->ordered()
                    ->get()
                    ->map(static fn (self $update): array => $update->toFeedPayload())
                    ->values()
                    ->all();
            }
        );
    }

    /**
     * @return array{total_count: int, unread_count: int, popup_update: array<string, mixed>|null}
     */
    public static function summaryForReader(string $readerType, int $readerId): array
    {
        $portal = $readerType === 'admin' ? 'admin' : 'user';
        $published = self::publishedForPortal($portal);

        if ($published === []) {
            return [
                'total_count' => 0,
                'unread_count' => 0,
                'popup_update' => null,
            ];
        }

        $ids = array_column($published, 'id');
        $readMap = WebUpdateRead::query()
            ->where('reader_type', $portal)
            ->where('reader_id', $readerId)
            ->whereIn('web_update_id', $ids)
            ->pluck('web_update_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $unreadCount = 0;
        $popupUpdate = null;

        foreach ($published as $item) {
            if (isset($readMap[$item['id']])) {
                continue;
            }

            $unreadCount++;
            if ($popupUpdate === null && ($item['show_popup'] ?? false) === true) {
                $popupUpdate = $item;
            }
        }

        return [
            'total_count' => count($published),
            'unread_count' => $unreadCount,
            'popup_update' => $popupUpdate,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function listForReader(string $readerType, int $readerId): array
    {
        $portal = $readerType === 'admin' ? 'admin' : 'user';
        $published = self::publishedForPortal($portal);

        if ($published === []) {
            return [];
        }

        $ids = array_column($published, 'id');
        $readMap = WebUpdateRead::query()
            ->where('reader_type', $portal)
            ->where('reader_id', $readerId)
            ->whereIn('web_update_id', $ids)
            ->pluck('web_update_id')
            ->map(static fn ($id): int => (int) $id)
            ->flip()
            ->all();

        return array_map(static function (array $item) use ($readMap): array {
            $item['is_read'] = isset($readMap[$item['id']]);

            return $item;
        }, $published);
    }

    /**
     * @param  array<int, int>  $updateIds
     */
    public static function markAsReadFor(string $readerType, int $readerId, array $updateIds = []): void
    {
        $portal = $readerType === 'admin' ? 'admin' : 'user';
        $published = self::publishedForPortal($portal);

        if ($published === []) {
            return;
        }

        $allowedIds = array_column($published, 'id');
        $targetIds = $updateIds !== []
            ? array_values(array_intersect($allowedIds, array_map('intval', $updateIds)))
            : $allowedIds;

        if ($targetIds === []) {
            return;
        }

        $now = now();
        $rows = array_map(static fn (int $updateId): array => [
            'web_update_id' => $updateId,
            'reader_type' => $portal,
            'reader_id' => $readerId,
            'read_at' => $now,
        ], $targetIds);

        WebUpdateRead::query()->insertOrIgnore($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function toFeedPayload(): array
    {
        $features = collect($this->features ?? [])
            ->filter(static fn ($item): bool => is_array($item) && trim((string) ($item['title'] ?? '')) !== '')
            ->map(static function (array $item): array {
                $cat = strtolower(trim((string) ($item['category'] ?? self::CATEGORY_NEW)));

                return [
                    'category' => in_array($cat, self::FEATURE_CATEGORIES, true) ? $cat : self::CATEGORY_NEW,
                    'title' => trim((string) ($item['title'] ?? '')),
                    'description' => trim((string) ($item['description'] ?? '')),
                ];
            })
            ->values()
            ->all();

        return [
            'id' => (int) $this->id,
            'version' => $this->version ? trim((string) $this->version) : null,
            'title' => (string) $this->title,
            'summary' => $this->summary ? trim((string) $this->summary) : null,
            'features' => $features,
            'image_url' => $this->image_path ? '/storage/'.ltrim((string) $this->image_path, '/') : null,
            'target_audience' => self::normalizeTargetAudience($this->target_audience),
            'show_popup' => (bool) $this->show_popup,
            'published_at' => $this->published_at?->toIso8601String() ?? $this->created_at?->toIso8601String(),
        ];
    }
}
