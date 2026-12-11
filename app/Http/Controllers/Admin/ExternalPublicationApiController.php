<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ExternalAuthorAlias;
use App\Models\ExternalPublication;
use App\Services\ExternalPublications\AlAzharPeduliScraperService;
use App\Services\ExternalPublications\ExternalAuthorMatcherService;
use App\Services\ExternalPublications\ExternalPublicationSyncService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExternalPublicationApiController extends Controller
{
    public function __construct(
        private readonly AlAzharPeduliScraperService $scraper,
        private readonly ExternalPublicationSyncService $syncService,
        private readonly ExternalAuthorMatcherService $matcher,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));
        $query = ExternalPublication::query()
            ->with(['matchedAdmin:id,name,username']);

        $this->applyFilters($query, $request, false);

        $paginated = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $items = collect($paginated->items())
            ->map(function (ExternalPublication $item): array {
                return array_merge($item->toArray(), [
                    'source_label' => ExternalPublication::sourceLabel((string) $item->source),
                    'is_manual' => $item->match_source === ExternalPublication::MATCH_MANUAL,
                ]);
            })
            ->values()
            ->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function kpi(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $base = ExternalPublication::query();
        $appliedPeriod = $this->applyFilters($base, $request, true);

        $summaryRow = (clone $base)
            ->selectRaw("
                COUNT(*) as total_publications,
                SUM(CASE WHEN LOWER(category) = 'berita' THEN 1 ELSE 0 END) as total_berita,
                SUM(CASE WHEN LOWER(category) = 'artikel' THEN 1 ELSE 0 END) as total_artikel,
                SUM(CASE WHEN matched_admin_id IS NOT NULL THEN 1 ELSE 0 END) as matched_publications,
                SUM(CASE WHEN matched_admin_id IS NULL THEN 1 ELSE 0 END) as unmatched_publications,
                COUNT(DISTINCT normalized_author_name) as unique_authors,
                MAX(synced_at) as last_synced_at
            ")
            ->first();

        $authorNamesByAdmin = (clone $base)
            ->whereNotNull('matched_admin_id')
            ->whereNotNull('author_name')
            ->select('matched_admin_id', 'author_name')
            ->distinct()
            ->get()
            ->groupBy('matched_admin_id')
            ->map(fn ($rows) => $rows->pluck('author_name')->filter()->values()->all());

        $byAdmin = (clone $base)
            ->join('admins', 'external_publications.matched_admin_id', '=', 'admins.id')
            ->selectRaw("
                external_publications.matched_admin_id as admin_id,
                admins.name as admin_name,
                admins.username as admin_username,
                COUNT(*) as total,
                SUM(CASE WHEN LOWER(external_publications.category) = 'berita' THEN 1 ELSE 0 END) as berita,
                SUM(CASE WHEN LOWER(external_publications.category) = 'artikel' THEN 1 ELSE 0 END) as artikel,
                MAX(external_publications.published_at) as latest_published_at
            ")
            ->groupBy('external_publications.matched_admin_id', 'admins.name', 'admins.username')
            ->orderByDesc('total')
            ->orderBy('admins.name')
            ->get()
            ->map(function ($row) use ($authorNamesByAdmin): array {
                $adminId = (int) $row->admin_id;
                $rawName = trim((string) ($row->admin_name ?? ''));
                $username = (string) ($row->admin_username ?? '');

                return [
                    'admin_id' => $adminId,
                    'name' => $rawName !== '' ? $rawName : $username,
                    'username' => $username,
                    'total' => (int) $row->total,
                    'berita' => (int) $row->berita,
                    'artikel' => (int) $row->artikel,
                    'latest_published_at' => $row->latest_published_at ? (string) $row->latest_published_at : null,
                    'author_names' => $authorNamesByAdmin->get($adminId, []),
                ];
            })
            ->values();

        $unmatchedAuthors = (clone $base)
            ->whereNull('matched_admin_id')
            ->whereNotNull('normalized_author_name')
            ->selectRaw("
                normalized_author_name,
                MAX(author_name) as author_name,
                COUNT(*) as total,
                SUM(CASE WHEN LOWER(category) = 'berita' THEN 1 ELSE 0 END) as berita,
                SUM(CASE WHEN LOWER(category) = 'artikel' THEN 1 ELSE 0 END) as artikel,
                MAX(published_at) as latest_published_at
            ")
            ->groupBy('normalized_author_name')
            ->orderByDesc('total')
            ->orderBy('author_name')
            ->get()
            ->map(fn ($row): array => [
                'author_name' => (string) $row->author_name,
                'normalized_author_name' => (string) $row->normalized_author_name,
                'total' => (int) $row->total,
                'berita' => (int) $row->berita,
                'artikel' => (int) $row->artikel,
                'latest_published_at' => $row->latest_published_at ? (string) $row->latest_published_at : null,
            ])
            ->values();

        $monthlyTrend = (clone $base)
            ->whereNotNull('published_at')
            ->selectRaw("
                SUBSTR(published_at, 1, 7) as ym,
                COUNT(*) as total,
                SUM(CASE WHEN LOWER(category) = 'berita' THEN 1 ELSE 0 END) as berita,
                SUM(CASE WHEN LOWER(category) = 'artikel' THEN 1 ELSE 0 END) as artikel
            ")
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->map(fn ($row): array => [
                'month' => (string) $row->ym,
                'total' => (int) $row->total,
                'berita' => (int) $row->berita,
                'artikel' => (int) $row->artikel,
            ])
            ->values();

        $bySource = (clone $base)
            ->selectRaw('
                external_publications.source as source,
                COUNT(*) as total,
                SUM(CASE WHEN matched_admin_id IS NOT NULL THEN 1 ELSE 0 END) as matched
            ')
            ->groupBy('external_publications.source')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => [
                'source' => (string) $row->source,
                'label' => ExternalPublication::sourceLabel((string) $row->source),
                'total' => (int) $row->total,
                'matched' => (int) $row->matched,
            ])
            ->values();

        return response()->json([
            'source' => $appliedPeriod['source'],
            'filters' => [
                'year' => $appliedPeriod['year'],
                'month' => $appliedPeriod['month'],
                'date_from' => $appliedPeriod['date_from'],
                'date_to' => $appliedPeriod['date_to'],
                'category' => $appliedPeriod['category'],
            ],
            'summary' => [
                'total_publications' => (int) ($summaryRow->total_publications ?? 0),
                'total_berita' => (int) ($summaryRow->total_berita ?? 0),
                'total_artikel' => (int) ($summaryRow->total_artikel ?? 0),
                'matched_publications' => (int) ($summaryRow->matched_publications ?? 0),
                'unmatched_publications' => (int) ($summaryRow->unmatched_publications ?? 0),
                'unique_authors' => (int) ($summaryRow->unique_authors ?? 0),
                'last_synced_at' => $summaryRow->last_synced_at
                    ? Carbon::parse((string) $summaryRow->last_synced_at)->toIso8601String()
                    : null,
            ],
            'by_source' => $bySource,
            'by_admin' => $byAdmin,
            'unmatched_authors' => $unmatchedAuthors,
            'monthly_trend' => $monthlyTrend,
        ]);
    }

    public function live(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $validated = $request->validate([
            'channel' => 'nullable|string|in:berita,artikel,all',
            'page' => 'nullable|integer|min:1|max:500',
        ]);

        $channel = (string) ($validated['channel'] ?? 'berita');
        $page = (int) ($validated['page'] ?? 1);

        try {
            $result = $this->scraper->fetchPage($channel, $page);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal mengambil data langsung dari alazharpeduli.or.id.',
                'error' => $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'channel' => $result['channel'],
            'current_page' => $result['current_page'],
            'last_page' => $result['last_page'],
            'clamped' => $result['clamped'],
            'count' => count($result['items']),
            'items' => $result['items'],
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $validated = $request->validate([
            'channels' => 'nullable|array|min:1',
            'channels.*' => 'string|in:berita,artikel,all',
            'max_pages' => 'nullable|integer|min:1|max:50',
            'start_page' => 'nullable|integer|min:1|max:5000',
            'full' => 'nullable|boolean',
            'since' => 'nullable|date_format:Y-m-d',
        ]);

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        try {
            $summary = $this->syncService->sync([
                'channels' => $validated['channels'] ?? ['berita', 'artikel'],
                'max_pages' => $validated['max_pages'] ?? 5,
                'start_page' => (int) ($validated['start_page'] ?? 1),
                'full' => (bool) ($validated['full'] ?? false),
                'since' => $validated['since'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Sinkronisasi publikasi eksternal gagal.',
                'error' => $e->getMessage(),
            ], 502);
        }

        return response()->json([
            'message' => 'Sinkronisasi publikasi eksternal selesai.',
            'data' => $summary,
        ]);
    }

    public function storeItem(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $validated = $request->validate([
            'source' => 'required|string|max:64',
            'category' => 'required|string|max:50',
            'title' => 'required|string|max:500',
            'published_at' => 'required|date_format:Y-m-d',
            'admin_id' => 'nullable|integer|exists:admins,id',
            'author_name' => 'nullable|string|max:150',
            'url' => 'nullable|url|max:500',
            'excerpt' => 'nullable|string|max:2000',
            'external_key' => 'nullable|string|max:180',
        ]);

        $source = ExternalPublication::normalizeSource((string) $validated['source']);
        $category = trim((string) preg_replace('/\s+/u', ' ', (string) $validated['category']));
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $validated['title']));
        $rawAuthorName = trim((string) preg_replace('/\s+/u', ' ', (string) ($validated['author_name'] ?? '')));
        $adminId = isset($validated['admin_id']) && $validated['admin_id'] !== null ? (int) $validated['admin_id'] : null;

        if ($adminId === null && $rawAuthorName === '') {
            throw ValidationException::withMessages([
                'admin_id' => 'Pilih individu atau isi nama penulis eksternal.',
            ]);
        }

        if ($adminId !== null) {
            $targetAdmin = Admin::findOrFail($adminId);
            $authorName = $rawAuthorName !== '' ? $rawAuthorName : $targetAdmin->name;
            $matchedAdminId = $targetAdmin->id;
            $normalizedAuthorName = ExternalPublication::normalizeAuthorName($authorName);
            $matchSource = ExternalPublication::MATCH_MANUAL;
        } else {
            $lookup = $this->matcher->buildLookup($source);
            $resolved = $this->matcher->resolve($rawAuthorName, $lookup);
            $authorName = $rawAuthorName;
            $matchedAdminId = $resolved['matched_admin_id'];
            $normalizedAuthorName = $resolved['normalized_author_name'];
            $matchSource = $resolved['match_source'] ?? ExternalPublication::MATCH_MANUAL;
        }

        $rawExternalKey = trim((string) ($validated['external_key'] ?? ''));
        $externalKey = $rawExternalKey !== '' ? substr($rawExternalKey, 0, 180) : ('manual/' . Str::uuid()->toString());
        $slugBase = Str::slug(Str::limit($title, 80, ''));
        $slug = $slugBase !== '' ? $slugBase : Str::random(10);

        $item = ExternalPublication::updateOrCreate(
            [
                'source' => $source,
                'external_key' => $externalKey,
            ],
            [
                'slug' => substr($slug, 0, 255),
                'category' => substr($category, 0, 50),
                'title' => substr($title, 0, 500),
                'url' => substr(trim((string) ($validated['url'] ?? '')), 0, 500),
                'thumbnail_url' => null,
                'excerpt' => isset($validated['excerpt']) && trim((string) $validated['excerpt']) !== ''
                    ? trim((string) $validated['excerpt'])
                    : null,
                'tags' => null,
                'author_name' => $authorName !== '' ? substr($authorName, 0, 150) : null,
                'normalized_author_name' => $normalizedAuthorName,
                'matched_admin_id' => $matchedAdminId,
                'match_source' => $matchSource,
                'published_at' => $validated['published_at'],
                'synced_at' => now(),
            ]
        );

        $item->load('matchedAdmin:id,name,username');

        return response()->json([
            'message' => 'Aktivitas platform eksternal berhasil dicatat.',
            'item' => array_merge($item->toArray(), [
                'source_label' => ExternalPublication::sourceLabel((string) $item->source),
                'is_manual' => $item->match_source === ExternalPublication::MATCH_MANUAL,
            ]),
        ], $item->wasRecentlyCreated ? 201 : 200);
    }

    public function destroyItem(Request $request, ExternalPublication $externalPublication): JsonResponse
    {
        $this->ensureAuthorized($request);

        if ($externalPublication->match_source !== ExternalPublication::MATCH_MANUAL) {
            return response()->json([
                'message' => 'Hanya catatan manual platform eksternal yang dapat dihapus.',
            ], 422);
        }

        $externalPublication->delete();

        return response()->json([
            'deleted' => true,
        ]);
    }

    public function aliasesIndex(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $source = $this->resolveSource($request);
        $allSources = strtolower($source) === 'all';

        $aliasesQuery = ExternalAuthorAlias::query()
            ->with('admin:id,name,username')
            ->orderBy('author_name');

        if (! $allSources) {
            $aliasesQuery->where('source', $source);
        }

        $aliases = $aliasesQuery->get()->map(function (ExternalAuthorAlias $alias): array {
            return array_merge($alias->toArray(), [
                'source_label' => ExternalPublication::sourceLabel((string) $alias->source),
            ]);
        })->values();

        $unmatchedQuery = ExternalPublication::query()
            ->whereNull('matched_admin_id')
            ->whereNotNull('normalized_author_name');

        if (! $allSources) {
            $unmatchedQuery->where('source', $source);
        }

        $unmatchedAuthors = $unmatchedQuery
            ->selectRaw('source, normalized_author_name, MAX(author_name) as author_name, COUNT(*) as total')
            ->groupBy('source', 'normalized_author_name')
            ->orderByDesc('total')
            ->orderBy('author_name')
            ->get()
            ->map(fn ($row): array => [
                'source' => (string) $row->source,
                'source_label' => ExternalPublication::sourceLabel((string) $row->source),
                'author_name' => (string) $row->author_name,
                'normalized_author_name' => (string) $row->normalized_author_name,
                'total' => (int) $row->total,
            ])
            ->values();

        $admins = Admin::query()
            ->orderBy('name')
            ->orderBy('username')
            ->get(['id', 'name', 'username'])
            ->map(fn (Admin $admin): array => [
                'id' => (int) $admin->id,
                'name' => $admin->name,
                'username' => $admin->username,
            ])
            ->values();

        return response()->json([
            'source' => $source,
            'aliases' => $aliases,
            'unmatched_authors' => $unmatchedAuthors,
            'admins' => $admins,
        ]);
    }

    public function storeAlias(Request $request): JsonResponse
    {
        $this->ensureAuthorized($request);

        $validated = $request->validate([
            'author_name' => 'required|string|max:150',
            'admin_id' => 'required|integer|exists:admins,id',
            'source' => 'nullable|string|max:64',
        ]);

        $rawSource = trim((string) ($validated['source'] ?? ''));
        $source = ($rawSource === '' || strtolower($rawSource) === 'all')
            ? ExternalPublication::SOURCE_ALAZHARPEDULI
            : ExternalPublication::normalizeSource($rawSource);
        $rawAuthorName = trim((string) preg_replace('/\s+/u', ' ', (string) $validated['author_name']));
        $normalized = ExternalPublication::normalizeAuthorName($rawAuthorName);

        if ($normalized === null) {
            throw ValidationException::withMessages([
                'author_name' => 'Nama penulis eksternal tidak boleh kosong.',
            ]);
        }

        $alias = ExternalAuthorAlias::updateOrCreate(
            [
                'source' => $source,
                'normalized_author_name' => $normalized,
            ],
            [
                'author_name' => $rawAuthorName,
                'admin_id' => (int) $validated['admin_id'],
            ]
        );

        $rematchedCount = $this->matcher->rematchAuthor($source, $normalized);
        $alias->load('admin:id,name,username');

        return response()->json([
            'message' => 'Pemetaan alias penulis berhasil disimpan.',
            'alias' => $alias,
            'rematched_count' => $rematchedCount,
        ], $alias->wasRecentlyCreated ? 201 : 200);
    }

    public function destroyAlias(Request $request, ExternalAuthorAlias $alias): JsonResponse
    {
        $this->ensureAuthorized($request);

        $source = $alias->source;
        $normalized = $alias->normalized_author_name;
        $alias->delete();

        $rematchedCount = $this->matcher->rematchAuthor($source, $normalized);

        return response()->json([
            'deleted' => true,
            'rematched_count' => $rematchedCount,
        ]);
    }

    private function ensureAuthorized(Request $request): Admin
    {
        $user = $request->user('admin') ?? $request->user();
        if (! $user instanceof Admin || ! $user->can('akses-laporan')) {
            abort(403, 'Kamu tidak memiliki izin untuk mengakses data publikasi eksternal.');
        }

        return $user;
    }

    private function resolveSource(Request $request): string
    {
        $raw = trim((string) $request->input('source', ''));

        return $raw !== '' ? $raw : ExternalPublication::SOURCE_ALAZHARPEDULI;
    }

    /**
     * @return array{source: string, year: ?string, month: ?string, date_from: ?string, date_to: ?string, category: ?string}
     */
    private function applyFilters(Builder $query, Request $request, bool $defaultCurrentYear): array
    {
        $source = $this->resolveSource($request);
        if (strtolower($source) !== 'all') {
            $query->where('external_publications.source', $source);
        }

        $dateFrom = $this->normalizeDate($request->input('date_from'));
        $dateTo = $this->normalizeDate($request->input('date_to'));
        $rawYear = trim((string) ($request->input('year') ?? ''));
        $rawMonth = trim((string) ($request->input('month') ?? ''));
        $allPeriods = $request->boolean('all') || strtolower($rawYear) === 'all';

        $appliedYear = null;
        $appliedMonth = null;

        if ($dateFrom !== null && $dateTo !== null) {
            $query->whereBetween('external_publications.published_at', [$dateFrom, $dateTo]);
        } elseif ($dateFrom !== null) {
            $query->where('external_publications.published_at', '>=', $dateFrom);
        } elseif ($dateTo !== null) {
            $query->where('external_publications.published_at', '<=', $dateTo);
        } elseif (! $allPeriods) {
            if ($rawYear !== '' && ctype_digit($rawYear)) {
                $appliedYear = $rawYear;
            } elseif ($defaultCurrentYear) {
                $appliedYear = date('Y');
            }

            if ($appliedYear !== null) {
                $query->whereYear('external_publications.published_at', (int) $appliedYear);
            }

            if ($rawMonth !== '' && ctype_digit($rawMonth) && (int) $rawMonth >= 1 && (int) $rawMonth <= 12) {
                $appliedMonth = (string) ((int) $rawMonth);
                $query->whereMonth('external_publications.published_at', (int) $appliedMonth);
            }
        }

        $category = trim((string) ($request->input('category') ?? ''));
        if ($category !== '') {
            $query->whereRaw('LOWER(external_publications.category) = ?', [mb_strtolower($category, 'UTF-8')]);
        }

        if ($request->filled('admin_id') && ctype_digit((string) $request->input('admin_id'))) {
            $query->where('external_publications.matched_admin_id', (int) $request->input('admin_id'));
        }

        $author = ExternalPublication::normalizeAuthorName($request->input('author'));
        if ($author !== null) {
            $query->where('external_publications.normalized_author_name', $author);
        }

        $matched = strtolower(trim((string) ($request->input('matched') ?? '')));
        if ($matched === 'matched') {
            $query->whereNotNull('external_publications.matched_admin_id');
        } elseif ($matched === 'unmatched') {
            $query->whereNull('external_publications.matched_admin_id');
        }

        $search = trim((string) ($request->input('search') ?? ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('external_publications.title', 'like', "%{$search}%")
                    ->orWhere('external_publications.author_name', 'like', "%{$search}%")
                    ->orWhere('external_publications.slug', 'like', "%{$search}%");
            });
        }

        return [
            'source' => $source,
            'year' => $appliedYear,
            'month' => $appliedMonth,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'category' => $category !== '' ? $category : null,
        ];
    }

    private function normalizeDate(mixed $raw): ?string
    {
        if (! is_string($raw) && ! is_numeric($raw)) {
            return null;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        try {
            return Carbon::parse($trimmed)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
