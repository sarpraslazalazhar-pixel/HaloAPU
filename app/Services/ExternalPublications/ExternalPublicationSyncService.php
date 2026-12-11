<?php

namespace App\Services\ExternalPublications;

use App\Models\ExternalPublication;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ExternalPublicationSyncService
{
    public function __construct(
        private readonly AlAzharPeduliScraperService $scraper,
        private readonly ExternalAuthorMatcherService $matcher,
    ) {}

    /**
     * Sync publications from alazharpeduli.or.id into external_publications with author matching.
     *
     * @param  array{
     *     source?: string,
     *     channels?: array<int, string>,
     *     max_pages?: int|null,
     *     start_page?: int,
     *     full?: bool,
     *     since?: string|null,
     *     on_page?: callable(string, int, int, int): void|null
     * }  $options
     * @return array{
     *     source: string,
     *     channels: array<int, string>,
     *     pages_scanned: int,
     *     fetched: int,
     *     created: int,
     *     updated: int,
     *     matched: int,
     *     unmatched: int,
     *     has_more: bool,
     *     channel_progress: array<string, array{start_page: int, end_page: int, last_page: int, pages_scanned: int, has_more: bool, next_page: int|null}>,
     *     synced_at: string
     * }
     */
    public function sync(array $options = []): array
    {
        $source = (string) ($options['source'] ?? ExternalPublication::SOURCE_ALAZHARPEDULI);
        $channels = $this->normalizeChannels($options['channels'] ?? ['berita', 'artikel']);
        $rawMaxPages = array_key_exists('max_pages', $options) ? $options['max_pages'] : 5;
        $maxPages = ($rawMaxPages === null || $rawMaxPages === '' || (int) $rawMaxPages <= 0) ? null : (int) $rawMaxPages;
        $startPage = max(1, (int) ($options['start_page'] ?? 1));
        $full = (bool) ($options['full'] ?? false);
        $since = isset($options['since']) && trim((string) $options['since']) !== ''
            ? trim((string) $options['since'])
            : null;
        $onPage = isset($options['on_page']) && is_callable($options['on_page']) ? $options['on_page'] : null;

        $lookup = $this->matcher->buildLookup($source);
        $syncedAt = now();

        $pagesScanned = 0;
        $fetched = 0;
        $created = 0;
        $updated = 0;
        $matched = 0;
        $unmatched = 0;
        $channelProgress = [];

        foreach ($channels as $channel) {
            $seenKeys = [];
            $page = $startPage;
            $channelPagesScanned = 0;
            $channelLastPage = $startPage;
            $lastScannedPage = $startPage - 1;
            $stoppedEarly = false;

            while (true) {
                if ($maxPages !== null && $channelPagesScanned >= $maxPages) {
                    break;
                }

                $result = $this->scraper->fetchPage($channel, $page);
                $pagesScanned++;
                $channelPagesScanned++;
                $lastScannedPage = $page;
                $channelLastPage = max(1, (int) ($result['last_page'] ?? 1));

                $items = $result['items'];
                if (($result['clamped'] && $page > 1) || empty($items)) {
                    $stoppedEarly = true;
                    break;
                }

                $unseenItems = array_values(array_filter(
                    $items,
                    static fn (array $item) => ! isset($seenKeys[$item['external_key']])
                ));

                if (empty($unseenItems)) {
                    $stoppedEarly = true;
                    break;
                }

                if ($onPage !== null) {
                    $onPage($channel, $page, $channelLastPage, count($unseenItems));
                }

                $pageKeys = array_values(array_unique(array_column($unseenItems, 'external_key')));
                $existingRows = ExternalPublication::query()
                    ->where('source', $source)
                    ->whereIn('external_key', $pageKeys)
                    ->get(['external_key', 'match_source'])
                    ->keyBy('external_key');

                $pageNew = 0;
                $pageHasDatedItem = false;
                $pageHasItemOnOrAfterSince = false;

                DB::transaction(function () use (
                    $unseenItems,
                    $source,
                    $lookup,
                    $syncedAt,
                    $existingRows,
                    &$seenKeys,
                    &$fetched,
                    &$created,
                    &$updated,
                    &$matched,
                    &$unmatched,
                    &$pageNew,
                    &$pageHasDatedItem,
                    &$pageHasItemOnOrAfterSince,
                    $since,
                ): void {
                    foreach ($unseenItems as $item) {
                        $key = (string) $item['external_key'];
                        if (isset($seenKeys[$key])) {
                            continue;
                        }
                        $seenKeys[$key] = true;
                        $fetched++;

                        $publishedAt = $item['published_at'];
                        if ($since !== null && $publishedAt !== null) {
                            $pageHasDatedItem = true;
                            if ($publishedAt >= $since) {
                                $pageHasItemOnOrAfterSince = true;
                            }
                        }

                        $existing = $existingRows->get($key);
                        $isManualLock = $existing !== null && $existing->match_source === ExternalPublication::MATCH_MANUAL;

                        $match = $this->matcher->resolve($item['author_name'], $lookup);
                        if (! $isManualLock) {
                            if ($match['matched_admin_id'] !== null) {
                                $matched++;
                            } else {
                                $unmatched++;
                            }
                        } else {
                            $matched++;
                        }

                        $attributes = [
                            'slug' => $item['slug'],
                            'category' => $item['category'],
                            'title' => $item['title'],
                            'url' => $item['url'],
                            'thumbnail_url' => $item['thumbnail_url'],
                            'excerpt' => $item['excerpt'],
                            'tags' => $item['tags'],
                            'author_name' => $item['author_name'],
                            'normalized_author_name' => $match['normalized_author_name'],
                            'published_at' => $publishedAt,
                            'synced_at' => $syncedAt,
                        ];

                        if (! $isManualLock) {
                            $attributes['matched_admin_id'] = $match['matched_admin_id'];
                            $attributes['match_source'] = $match['match_source'];
                        }

                        $record = ExternalPublication::updateOrCreate(
                            [
                                'source' => $source,
                                'external_key' => $key,
                            ],
                            $attributes
                        );

                        if ($record->wasRecentlyCreated) {
                            $created++;
                            $pageNew++;
                        } else {
                            $updated++;
                        }
                    }
                });

                if ($page >= $channelLastPage) {
                    break;
                }

                if ($since !== null && $pageHasDatedItem && ! $pageHasItemOnOrAfterSince) {
                    $stoppedEarly = true;
                    break;
                }

                if (! $full && $since === null && $pageNew === 0 && $existingRows->count() === count($pageKeys)) {
                    $stoppedEarly = true;
                    break;
                }

                $page++;
            }

            $hasMore = ! $stoppedEarly && $lastScannedPage >= $startPage && $lastScannedPage < $channelLastPage;
            $channelProgress[$channel] = [
                'start_page' => $startPage,
                'end_page' => $lastScannedPage >= $startPage ? $lastScannedPage : $startPage,
                'last_page' => $channelLastPage,
                'pages_scanned' => $channelPagesScanned,
                'has_more' => $hasMore,
                'next_page' => $hasMore ? $lastScannedPage + 1 : null,
            ];
        }

        $anyHasMore = false;
        foreach ($channelProgress as $progress) {
            if ($progress['has_more']) {
                $anyHasMore = true;
                break;
            }
        }

        return [
            'source' => $source,
            'channels' => $channels,
            'pages_scanned' => $pagesScanned,
            'fetched' => $fetched,
            'created' => $created,
            'updated' => $updated,
            'matched' => $matched,
            'unmatched' => $unmatched,
            'has_more' => $anyHasMore,
            'channel_progress' => $channelProgress,
            'synced_at' => $syncedAt->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, string>  $channels
     * @return array<int, string>
     */
    private function normalizeChannels(array $channels): array
    {
        $valid = [];
        foreach ($channels as $ch) {
            $clean = strtolower(trim((string) $ch));
            if ($clean === '') {
                continue;
            }
            if (! array_key_exists($clean, AlAzharPeduliScraperService::CHANNEL_PATHS)) {
                throw new InvalidArgumentException("Channel '{$clean}' tidak valid.");
            }
            $valid[] = $clean;
        }

        $unique = array_values(array_unique($valid));
        if (empty($unique)) {
            throw new InvalidArgumentException('Minimal satu channel harus dipilih.');
        }

        return $unique;
    }
}
