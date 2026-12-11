<?php

namespace App\Services\ExternalPublications;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class AlAzharPeduliScraperService
{
    public const DEFAULT_BASE_URL = 'https://alazharpeduli.or.id';

    /**
     * @var array<string, string>
     */
    public const CHANNEL_PATHS = [
        'berita' => '/publikasi/artikel-berita/category/berita',
        'artikel' => '/publikasi/artikel-berita/category/artikel',
        'all' => '/publikasi/artikel-berita/all',
    ];

    private string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $configured = $baseUrl ?? (string) config('services.alazharpeduli.base_url', self::DEFAULT_BASE_URL);
        $this->baseUrl = rtrim($configured !== '' ? $configured : self::DEFAULT_BASE_URL, '/');
    }

    /**
     * Fetch and parse a single paginated listing page from alazharpeduli.or.id.
     *
     * @return array{
     *     channel: string,
     *     requested_page: int,
     *     current_page: int,
     *     last_page: int,
     *     clamped: bool,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function fetchPage(string $channel = 'berita', int $page = 1): array
    {
        if (! array_key_exists($channel, self::CHANNEL_PATHS)) {
            throw new InvalidArgumentException("Channel '{$channel}' tidak didukung.");
        }

        if ($page < 1) {
            throw new InvalidArgumentException('Nomor halaman minimal adalah 1.');
        }

        $url = $this->baseUrl . self::CHANNEL_PATHS[$channel];

        $response = Http::withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
        ])
            ->timeout(25)
            ->retry(2, 400)
            ->get($url, ['page_publikasi' => $page])
            ->throw();

        return $this->parseListingHtml($response->body(), $channel, $page);
    }

    /**
     * Parse server-rendered listing HTML from alazharpeduli.or.id into structured publication records.
     *
     * @return array{
     *     channel: string,
     *     requested_page: int,
     *     current_page: int,
     *     last_page: int,
     *     clamped: bool,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function parseListingHtml(string $html, string $channel = 'berita', int $requestedPage = 1): array
    {
        if (trim($html) === '') {
            return [
                'channel' => $channel,
                'requested_page' => $requestedPage,
                'current_page' => $requestedPage,
                'last_page' => 1,
                'clamped' => $requestedPage > 1,
                'items' => [],
            ];
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }

        $xpath = new DOMXPath($dom);

        $activePage = null;
        $activeNodes = $xpath->query("//ul[contains(concat(' ', normalize-space(@class), ' '), ' pagination ')]//li[contains(concat(' ', normalize-space(@class), ' '), ' active ')]//a");
        if ($activeNodes && $activeNodes->length > 0) {
            $rawActive = $this->cleanText($activeNodes->item(0)?->textContent ?? '');
            if ($rawActive !== '' && ctype_digit($rawActive)) {
                $activePage = (int) $rawActive;
            }
        }

        $lastPage = max($activePage ?? 1, 1);
        $pageLinks = $xpath->query("//ul[contains(concat(' ', normalize-space(@class), ' '), ' pagination ')]//a/@href");
        if ($pageLinks) {
            foreach ($pageLinks as $attr) {
                if (preg_match('/[?&]page_publikasi=(\d+)/', (string) $attr->nodeValue, $m)) {
                    $lastPage = max($lastPage, (int) $m[1]);
                }
            }
        }

        $items = [];
        $articles = $xpath->query("//article[contains(concat(' ', normalize-space(@class), ' '), ' az-post ')]");
        if ($articles) {
            foreach ($articles as $article) {
                if (! $article instanceof DOMElement) {
                    continue;
                }

                $parsed = $this->parseArticleNode($xpath, $article, $channel);
                if ($parsed !== null) {
                    $items[] = $parsed;
                }
            }
        }

        $clamped = ($activePage !== null && $activePage < $requestedPage) || ($requestedPage > $lastPage);

        return [
            'channel' => $channel,
            'requested_page' => $requestedPage,
            'current_page' => $activePage ?? $requestedPage,
            'last_page' => $lastPage,
            'clamped' => $clamped,
            'items' => $items,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseArticleNode(DOMXPath $xpath, DOMElement $article, string $channel): ?array
    {
        $titleLink = $this->firstNode($xpath, ".//a[contains(concat(' ', normalize-space(@class), ' '), ' az-post__title ')]", $article);
        $mediaLink = $this->firstNode($xpath, ".//a[contains(concat(' ', normalize-space(@class), ' '), ' az-post__media ')]", $article);

        $rawHref = '';
        if ($titleLink instanceof DOMElement && $titleLink->hasAttribute('href')) {
            $rawHref = trim($titleLink->getAttribute('href'));
        } elseif ($mediaLink instanceof DOMElement && $mediaLink->hasAttribute('href')) {
            $rawHref = trim($mediaLink->getAttribute('href'));
        }

        $url = $this->resolveUrl($rawHref);
        if ($url === '') {
            return null;
        }

        $title = $this->cleanText($titleLink?->textContent ?? '');
        if ($title === '') {
            $imgAlt = $this->firstNode($xpath, './/img/@alt', $article);
            $title = $this->cleanText($imgAlt?->nodeValue ?? '');
        }
        if ($title === '') {
            return null;
        }

        [$externalKey, $slug] = $this->extractIdentity($url);

        $tagNode = $this->firstNode($xpath, ".//span[contains(concat(' ', normalize-space(@class), ' '), ' az-tag ')]", $article);
        $category = $this->cleanText($tagNode?->textContent ?? '');
        if ($category === '') {
            $category = ($channel === 'artikel' || str_contains(strtolower($url), '/publikasi/artikel/'))
                ? 'Artikel'
                : 'Berita';
        }

        $imgSrcNode = $this->firstNode($xpath, ".//a[contains(concat(' ', normalize-space(@class), ' '), ' az-post__media ')]//img/@src", $article);
        $thumbnailUrl = $this->resolveUrl(trim((string) ($imgSrcNode?->nodeValue ?? '')));

        $authorName = null;
        $publishedAt = null;
        $metaSpans = $xpath->query(".//div[contains(concat(' ', normalize-space(@class), ' '), ' az-meta ')]/span", $article);
        if ($metaSpans) {
            foreach ($metaSpans as $span) {
                $text = $this->cleanText($span->textContent ?? '');
                if ($text === '') {
                    continue;
                }

                if ($publishedAt === null && preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $text)) {
                    $parsedDate = $this->parseIndonesianSlashDate($text);
                    if ($parsedDate !== null) {
                        $publishedAt = $parsedDate;
                        continue;
                    }
                }

                if ($authorName === null) {
                    $authorName = $text;
                }
            }
        }

        $excerptNode = $this->firstNode($xpath, ".//p[contains(concat(' ', normalize-space(@class), ' '), ' az-body ')]", $article);
        $excerpt = $this->cleanText($excerptNode?->textContent ?? '');

        $tags = [];
        $tagLinks = $xpath->query(".//div[contains(concat(' ', normalize-space(@class), ' '), ' az-tags ')]//a", $article);
        if ($tagLinks) {
            foreach ($tagLinks as $tagLink) {
                $tagText = $this->cleanText($tagLink->textContent ?? '');
                if ($tagText !== '') {
                    $tags[] = $tagText;
                }
            }
        }

        return [
            'external_key' => $externalKey,
            'slug' => $slug,
            'category' => $category,
            'title' => $title,
            'url' => $url,
            'thumbnail_url' => $thumbnailUrl !== '' ? $thumbnailUrl : null,
            'excerpt' => $excerpt !== '' ? $excerpt : null,
            'tags' => array_values(array_unique($tags)),
            'author_name' => $authorName,
            'published_at' => $publishedAt,
        ];
    }

    private function firstNode(DOMXPath $xpath, string $expression, ?DOMElement $context = null): mixed
    {
        $nodes = $xpath->query($expression, $context);

        return ($nodes && $nodes->length > 0) ? $nodes->item(0) : null;
    }

    private function cleanText(string $raw): string
    {
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $decoded));
    }

    private function resolveUrl(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }

        return $this->baseUrl . '/' . ltrim($raw, '/');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractIdentity(string $url): array
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $trimmedPath = trim($path, '/');

        if (preg_match('~^publikasi/([^/]+)/p/([^/?#]+)$~i', $trimmedPath, $m)) {
            $slug = substr(trim($m[2]), 0, 255);
            $rawKey = strtolower(trim($m[1])) . '/' . trim($m[2]);
        } else {
            $slug = substr((string) basename($trimmedPath) ?: sha1($url), 0, 255);
            $rawKey = $trimmedPath !== '' ? $trimmedPath : sha1($url);
        }

        if (strlen($rawKey) > 180) {
            $rawKey = substr($rawKey, 0, 140) . '-' . substr(sha1($url), 0, 12);
        }

        return [$rawKey, $slug];
    }

    private function parseIndonesianSlashDate(string $value): ?string
    {
        try {
            $dt = Carbon::createFromFormat('d/m/Y', $value);

            return $dt && $dt->format('d/m/Y') === $value ? $dt->format('Y-m-d') : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
