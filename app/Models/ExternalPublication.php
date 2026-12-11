<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ExternalPublication extends Model
{
    public const SOURCE_ALAZHARPEDULI = 'alazharpeduli';

    public const MATCH_ALIAS = 'alias';

    public const MATCH_AUTO_NAME = 'auto_name';

    public const MATCH_AUTO_USERNAME = 'auto_username';

    public const MATCH_MANUAL = 'manual';

    /**
     * Registry of common external platforms; arbitrary custom sources are also supported dynamically.
     *
     * @var array<string, string>
     */
    public const KNOWN_SOURCES = [
        'alazharpeduli' => 'Al Azhar Peduli (Web)',
        'instagram' => 'Instagram',
        'youtube' => 'YouTube',
        'tiktok' => 'TikTok',
        'facebook' => 'Facebook',
        'linkedin' => 'LinkedIn',
        'website_lain' => 'Website Lain',
        'manual' => 'Aktivitas Eksternal',
    ];

    protected $fillable = [
        'source',
        'external_key',
        'slug',
        'category',
        'title',
        'url',
        'thumbnail_url',
        'excerpt',
        'tags',
        'author_name',
        'normalized_author_name',
        'matched_admin_id',
        'match_source',
        'published_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'published_at' => 'date:Y-m-d',
            'synced_at' => 'datetime',
            'matched_admin_id' => 'integer',
        ];
    }

    public function matchedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'matched_admin_id');
    }

    /**
     * Normalize an external author display name for case- and whitespace-insensitive matching.
     */
    public static function normalizeAuthorName(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $collapsed = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($collapsed === '') {
            return null;
        }

        return mb_strtolower($collapsed, 'UTF-8');
    }

    /**
     * Resolve a human-friendly label for any platform source slug.
     */
    public static function sourceLabel(string $source): string
    {
        $key = strtolower(trim($source));
        if ($key === '') {
            return 'Platform Eksternal';
        }

        if (isset(self::KNOWN_SOURCES[$key])) {
            return self::KNOWN_SOURCES[$key];
        }

        $headline = Str::headline(str_replace(['_', '-'], ' ', $key));

        return $headline !== '' ? $headline : 'Platform Eksternal';
    }

    /**
     * Normalize an arbitrary platform identifier into a consistent slug key (max 64 chars).
     */
    public static function normalizeSource(string $raw): string
    {
        $slug = Str::slug(trim($raw), '_');
        if ($slug === '') {
            return self::MATCH_MANUAL;
        }

        return substr($slug, 0, 64);
    }

    /**
     * Return dropdown options for known external platforms.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function platformOptions(): array
    {
        $options = [];
        foreach (self::KNOWN_SOURCES as $value => $label) {
            $options[] = [
                'value' => $value,
                'label' => $label,
            ];
        }

        return $options;
    }
}
