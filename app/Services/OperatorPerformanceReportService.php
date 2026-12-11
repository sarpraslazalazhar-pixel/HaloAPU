<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Csat;
use App\Models\ExternalPublication;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketSlaTracking;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilderContract;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OperatorPerformanceReportService
{
    /**
     * @var array<int, string>
     */
    public const ACTIVE_STATUSES = [
        'open',
        'on_proses',
        'pending',
        'need_revision',
        'waiting_approval',
    ];

    /**
     * @var array<int, string>
     */
    public const SOLVED_STATUSES = [
        'solve',
        'selesai',
    ];

    /**
     * @var array<int, string>
     */
    public const REJECTED_STATUSES = [
        'reject',
        'dibatalkan',
    ];

    /**
     * @var array<int, string>
     */
    public const DEFAULT_OPERATOR_ROLES = [
        'Operator',
        'operator',
        'Admin',
        'admin',
    ];

    /**
     * Normalize report filters so index, ulasan, PDF, and Excel behave identically.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $filters): array
    {
        $dateFrom = $this->normalizeDateFilter($filters['date_from'] ?? null);
        $dateTo = $this->normalizeDateFilter($filters['date_to'] ?? null);

        $year = isset($filters['year']) && trim((string) $filters['year']) !== ''
            ? trim((string) $filters['year'])
            : null;
        $month = isset($filters['month']) && trim((string) $filters['month']) !== ''
            ? trim((string) $filters['month'])
            : null;

        if ($year === null && ! ($dateFrom && $dateTo) && ! ($dateFrom || $dateTo)) {
            $year = date('Y');
        }

        $unitId = isset($filters['unit_id']) && trim((string) $filters['unit_id']) !== ''
            ? $filters['unit_id']
            : null;
        $subUnitId = isset($filters['sub_unit_id']) && trim((string) $filters['sub_unit_id']) !== ''
            ? $filters['sub_unit_id']
            : null;
        $search = isset($filters['search']) && trim((string) $filters['search']) !== ''
            ? trim((string) $filters['search'])
            : null;

        return [
            'year' => $year,
            'month' => $month,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'unit_id' => $unitId,
            'sub_unit_id' => $subUnitId,
            'search' => $search,
        ];
    }

    private function normalizeDateFilter(mixed $raw): ?string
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

    /**
     * Build the single-source-of-truth operator performance report.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *     filters: array<string, mixed>,
     *     operators: Collection<int, array<string, mixed>>,
     *     summary: array<string, mixed>,
     *     workloadChartData: array<int, array<string, mixed>>,
     *     performanceChartData: array<int, array<string, mixed>>,
     * }
     */
    public function buildReport(array $filters): array
    {
        $normalizedFilters = $this->normalizeFilters($filters);
        $statsByAdmin = $this->aggregateStatsByAdmin($normalizedFilters);
        $external = $this->aggregateExternalPublications($normalizedFilters);
        $externalByAdmin = $external['by_admin'];

        $unitId = $normalizedFilters['unit_id'];
        $subUnitId = $normalizedFilters['sub_unit_id'];

        $activeAdminIds = $statsByAdmin
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();

        if ($unitId === null && $subUnitId === null && ! empty($externalByAdmin)) {
            $activeAdminIds = array_values(array_unique(array_merge($activeAdminIds, array_keys($externalByAdmin))));
        }

        $adminQuery = Admin::with(['roles:id,name', 'units:id,nama_unit', 'subUnits:id,nama_layanan'])
            ->where(function ($q) use ($activeAdminIds) {
                $q->whereHas('roles', fn ($r) => $r->whereIn('name', self::DEFAULT_OPERATOR_ROLES));
                if (! empty($activeAdminIds)) {
                    $q->orWhereIn('admins.id', $activeAdminIds);
                }
            });

        if ($unitId !== null) {
            $adminQuery->where(function ($q) use ($unitId, $activeAdminIds) {
                $q->whereHas('units', fn ($u) => $u->where('units.id', $unitId))
                    ->orWhereHas('subUnits', fn ($su) => $su->where('sub_units.unit_id', $unitId));

                if (! empty($activeAdminIds)) {
                    $q->orWhereIn('admins.id', $activeAdminIds);
                }
            });
        }

        $search = $normalizedFilters['search'];
        if ($search !== null) {
            $adminQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $operators = $adminQuery->orderBy('name')->get();

        $operatorWorkload = $operators
            ->map(function (Admin $operator) use ($statsByAdmin, $externalByAdmin): array {
                $stat = $statsByAdmin->get($operator->id);
                $ext = $externalByAdmin[$operator->id] ?? [
                    'total' => 0,
                    'berita' => 0,
                    'artikel' => 0,
                    'by_source' => [],
                ];

                $total = (int) ($stat->total_tickets ?? 0);
                $active = (int) ($stat->active_tickets ?? 0);
                $solved = (int) ($stat->solved_tickets ?? 0);
                $rejected = (int) ($stat->rejected_tickets ?? 0);
                $open = (int) ($stat->open_tickets ?? 0);

                $totalResponded = (int) ($stat->total_responded ?? 0);
                $totalResolved = (int) ($stat->total_resolved ?? 0);
                $resolutionBreaches = (int) ($stat->resolution_breaches ?? 0);
                $responseBreaches = (int) ($stat->response_breaches ?? 0);
                $totalBreaches = $resolutionBreaches + $responseBreaches;

                $resolutionCompliance = $totalResolved > 0
                    ? round((max(0, $totalResolved - $resolutionBreaches) / $totalResolved) * 100, 1)
                    : null;

                $totalReviews = (int) ($stat->total_reviews ?? 0);
                $ratingSum = (float) ($stat->rating_sum ?? 0);
                $avgRating = $totalReviews > 0 ? round($ratingSum / $totalReviews, 2) : null;

                $workloadAssessedCount = (int) ($stat->workload_assessed_count ?? 0);
                $workloadScoreSum = (float) ($stat->workload_score_sum ?? 0);
                $workloadAvgScore = $workloadAssessedCount > 0
                    ? round($workloadScoreSum / $workloadAssessedCount, 2)
                    : null;
                $workloadHeavyCount = (int) ($stat->workload_heavy_count ?? 0);
                $workloadEffortHours = round((float) ($stat->workload_effort_hours ?? 0), 2);

                return [
                    'id' => $operator->id,
                    'name' => $operator->name,
                    'username' => $operator->username,
                    'email' => $operator->email,
                    'no_wa' => $operator->no_wa,
                    'avatar_path' => $operator->avatar_path ?: ($operator->avatar ?? null),
                    'avatar_url' => $this->resolveAvatarUrl($operator),
                    'roles' => $operator->roles->pluck('name')->values()->all(),
                    'units' => $operator->units->pluck('nama_unit')->values()->all(),
                    'sub_units' => $operator->subUnits->pluck('nama_layanan')->values()->all(),
                    'total_tickets' => $total,
                    'active_tickets' => $active,
                    'solved_tickets' => $solved,
                    'rejected_tickets' => $rejected,
                    'open_tickets' => $open,
                    'total_responded' => $totalResponded,
                    'total_resolved' => $totalResolved,
                    'resolution_breaches' => $resolutionBreaches,
                    'response_breaches' => $responseBreaches,
                    'total_breaches' => $totalBreaches,
                    'resolution_compliance' => $resolutionCompliance,
                    'avg_rating' => $avgRating,
                    'total_reviews' => $totalReviews,
                    'workload_assessed_count' => $workloadAssessedCount,
                    'workload_avg_score' => $workloadAvgScore,
                    'workload_heavy_count' => $workloadHeavyCount,
                    'workload_effort_hours' => $workloadEffortHours,
                    'external_publications' => (int) $ext['total'],
                    'external_berita' => (int) $ext['berita'],
                    'external_artikel' => (int) $ext['artikel'],
                    'external_by_source' => $ext['by_source'],
                ];
            })
            ->sort(function (array $a, array $b): int {
                return ($b['active_tickets'] <=> $a['active_tickets'])
                    ?: ($b['solved_tickets'] <=> $a['solved_tickets'])
                    ?: ($b['total_tickets'] <=> $a['total_tickets'])
                    ?: ($b['external_publications'] <=> $a['external_publications'])
                    ?: strcasecmp((string) $a['name'], (string) $b['name'])
                    ?: strcmp((string) $a['name'], (string) $b['name'])
                    ?: ($a['id'] <=> $b['id']);
            })
            ->values();

        $totalOperators = $operatorWorkload->count();
        $activeOperators = $operatorWorkload->filter(
            fn (array $o) => $o['total_tickets'] > 0 || $o['external_publications'] > 0
        )->count();
        $totalAssignedTickets = (int) $operatorWorkload->sum('total_tickets');
        $totalActiveTickets = (int) $operatorWorkload->sum('active_tickets');
        $totalSolvedTickets = (int) $operatorWorkload->sum('solved_tickets');
        $totalRejectedTickets = (int) $operatorWorkload->sum('rejected_tickets');
        $totalResolutionBreaches = (int) $operatorWorkload->sum('resolution_breaches');
        $totalReviews = (int) $operatorWorkload->sum('total_reviews');
        $totalExternalPublications = (int) $operatorWorkload->sum('external_publications');
        $totalExternalBerita = (int) $operatorWorkload->sum('external_berita');
        $totalExternalArtikel = (int) $operatorWorkload->sum('external_artikel');
        $avgActivePerOperator = $totalOperators > 0 ? round($totalActiveTickets / $totalOperators, 1) : 0;

        $totalRatingSum = (float) $operatorWorkload->sum(function (array $o) use ($statsByAdmin): float {
            $stat = $statsByAdmin->get($o['id']);

            return (float) ($stat->rating_sum ?? 0);
        });
        $overallAvgRating = $totalReviews > 0 ? round($totalRatingSum / $totalReviews, 2) : 0;

        $complianceOperators = $operatorWorkload->filter(fn (array $o) => $o['resolution_compliance'] !== null);
        $avgCompliance = $complianceOperators->isNotEmpty()
            ? round((float) $complianceOperators->avg('resolution_compliance'), 1)
            : null;

        $activeBaseCount = max(1, $activeOperators);
        $externalContributorsCount = max(
            1,
            $operatorWorkload->filter(fn (array $o) => $o['external_publications'] > 0)->count() ?: $activeOperators
        );
        $teamBenchmark = [
            'team_avg_active' => $activeOperators > 0 ? round($totalActiveTickets / $activeBaseCount, 1) : 0.0,
            'team_avg_solved' => $activeOperators > 0 ? round($totalSolvedTickets / $activeBaseCount, 1) : 0.0,
            'team_avg_external' => $totalExternalPublications > 0 ? round($totalExternalPublications / $externalContributorsCount, 1) : 0.0,
            'team_avg_compliance' => $avgCompliance,
            'team_avg_rating' => $overallAvgRating > 0 ? $overallAvgRating : null,
            'team_avg_workload_score' => null,
        ];

        $operatorWorkload = $operatorWorkload->map(function (array $op) use ($teamBenchmark): array {
            $eval = $this->evaluateOperatorStatus([
                'total_tickets' => $op['total_tickets'],
                'active_tickets' => $op['active_tickets'],
                'solved_tickets' => $op['solved_tickets'],
                'rejected_tickets' => $op['rejected_tickets'],
                'total_resolved' => $op['total_resolved'],
                'resolution_compliance' => $op['resolution_compliance'],
                'response_compliance' => null,
                'total_breaches' => $op['total_breaches'],
                'avg_rating' => $op['avg_rating'],
                'total_reviews' => $op['total_reviews'],
                'workload_assessed_count' => $op['workload_assessed_count'],
                'workload_avg_score' => $op['workload_avg_score'],
                'workload_heavy_count' => $op['workload_heavy_count'],
                'workload_effort_hours' => $op['workload_effort_hours'],
                'external_publications' => $op['external_publications'],
                'external_sources_count' => count($op['external_by_source']),
                'live_active' => 0,
                'live_queue' => 0,
            ], $teamBenchmark);

            $op['performance_status'] = [
                'status_key' => $eval['status_key'],
                'label' => $eval['label'],
                'tone' => $eval['tone'],
            ];

            return $op;
        })->values();

        $workloadChartData = $operatorWorkload
            ->filter(fn (array $o) => $o['active_tickets'] > 0 || $o['solved_tickets'] > 0)
            ->take(10)
            ->values()
            ->map(fn (array $o) => [
                'name' => $o['name'],
                'active' => $o['active_tickets'],
                'solved' => $o['solved_tickets'],
            ])
            ->all();

        $performanceChartData = $operatorWorkload
            ->filter(fn (array $o) => $o['resolution_compliance'] !== null || $o['avg_rating'] !== null)
            ->take(10)
            ->values()
            ->map(fn (array $o) => [
                'name' => $o['name'],
                'sla' => $o['resolution_compliance'],
                'rating' => $o['avg_rating'],
            ])
            ->all();

        return [
            'filters' => $normalizedFilters,
            'operators' => $operatorWorkload,
            'summary' => [
                'totalOperators' => $totalOperators,
                'activeOperators' => $activeOperators,
                'totalAssigned' => $totalAssignedTickets,
                'totalActive' => $totalActiveTickets,
                'totalSolved' => $totalSolvedTickets,
                'totalRejected' => $totalRejectedTickets,
                'totalReviews' => $totalReviews,
                'totalResolutionBreaches' => $totalResolutionBreaches,
                'totalExternalPublications' => $totalExternalPublications,
                'totalExternalBerita' => $totalExternalBerita,
                'totalExternalArtikel' => $totalExternalArtikel,
                'avgActivePerOperator' => $avgActivePerOperator,
                'overallAvgRating' => $overallAvgRating,
                'avgCompliance' => $avgCompliance,
            ],
            'externalPublications' => $external['summary'],
            'workloadChartData' => $workloadChartData,
            'performanceChartData' => $performanceChartData,
        ];
    }

    /**
     * Fetch CSAT reviews attributed to the given admin using the same attribution and filter rules as the report.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function reviewsForAdmin(Admin $admin, array $filters, int $limit = 50): Collection
    {
        $normalizedFilters = $this->normalizeFilters($filters);

        $ticketIdsQuery = DB::query()
            ->fromSub($this->attributedTicketsQuery($normalizedFilters), 'attributed_tickets')
            ->where('attributed_tickets.responsible_admin_id', $admin->id)
            ->select('attributed_tickets.ticket_id');

        return Csat::query()
            ->whereIn('ticket_id', $ticketIdsQuery)
            ->with([
                'ticket' => fn ($q) => $q->select('id', 'sub_unit_id', 'status', 'created_at', 'form_data')
                    ->with(['subUnit:id,unit_id,nama_layanan', 'subUnit.unit:id,nama_unit']),
                'user:id,name,username,email,divisi_id',
                'user.divisi:id,nama_divisi',
                'admin:id,name,username',
            ])
            ->latest()
            ->limit($limit)
            ->get()
            ->map(function (Csat $csat): array {
                return [
                    'id' => $csat->id,
                    'rating' => $csat->rating,
                    'komentar' => $csat->komentar,
                    'created_at' => $csat->created_at?->format('d M Y H:i') ?? '-',
                    'ticket_id' => $csat->ticket?->formatted_id ?? (string) $csat->ticket_id,
                    'ticket_raw_id' => $csat->ticket_id,
                    'ticket_title' => $csat->ticket?->judul ?? '-',
                    'unit_nama' => $csat->ticket?->subUnit?->unit?->nama_unit ?? '-',
                    'layanan_nama' => $csat->ticket?->subUnit?->nama_layanan ?? '-',
                    'user_name' => $csat->user?->name
                        ?? $csat->user?->username
                        ?? $csat->admin?->name
                        ?? $csat->admin?->username
                        ?? 'User',
                    'divisi_nama' => $csat->user?->divisi?->nama_divisi ?? '-',
                ];
            });
    }

    /**
     * Build a human-readable period label for PDF and Excel exports.
     *
     * @param  array<string, mixed>  $normalizedFilters
     */
    public function buildPeriodeLabel(array $normalizedFilters): ?string
    {
        $dateFrom = $normalizedFilters['date_from'] ?? null;
        $dateTo = $normalizedFilters['date_to'] ?? null;
        $year = $normalizedFilters['year'] ?? null;
        $month = $normalizedFilters['month'] ?? null;

        try {
            if ($dateFrom && $dateTo) {
                return Carbon::parse($dateFrom)->format('d M Y') . ' - ' . Carbon::parse($dateTo)->format('d M Y');
            }
            if ($dateFrom) {
                return 'Mulai ' . Carbon::parse($dateFrom)->format('d M Y');
            }
            if ($dateTo) {
                return 'Sampai ' . Carbon::parse($dateTo)->format('d M Y');
            }
            if ($year && strtolower((string) $year) === 'all') {
                return 'Semua Tahun';
            }
            if ($year && $month && (int) $month >= 1 && (int) $month <= 12) {
                return Carbon::createFromDate((int) $year, (int) $month, 1)->translatedFormat('F Y');
            }
            if ($year) {
                return "Tahun {$year}";
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Build a human-readable filter label for PDF and Excel exports.
     *
     * @param  array<string, mixed>  $normalizedFilters
     */
    public function buildFilterLabel(array $normalizedFilters, string $unitPrefix = 'Unit'): ?string
    {
        $parts = [];

        if (! empty($normalizedFilters['unit_id'])) {
            $unit = Unit::find($normalizedFilters['unit_id']);
            if ($unit) {
                $parts[] = "{$unitPrefix} = {$unit->nama_unit}";
            }
        }
        if (! empty($normalizedFilters['sub_unit_id'])) {
            $sub = SubUnit::find($normalizedFilters['sub_unit_id']);
            if ($sub) {
                $parts[] = "Layanan = {$sub->nama_layanan}";
            }
        }
        if (! empty($normalizedFilters['search'])) {
            $parts[] = "Kata kunci = {$normalizedFilters['search']}";
        }

        return $parts ? implode(' | ', $parts) : null;
    }

    /**
     * Aggregate ticket, SLA, and CSAT metrics per attributed responsible admin.
     *
     * @param  array<string, mixed>  $normalizedFilters
     * @return Collection<int, object>
     */
    private function aggregateStatsByAdmin(array $normalizedFilters): Collection
    {
        $latestSlaIds = DB::table('ticket_sla_tracking')
            ->selectRaw('ticket_id, MAX(id) as max_id')
            ->groupBy('ticket_id');

        $latestSla = DB::table('ticket_sla_tracking as sla')
            ->joinSub($latestSlaIds, 'latest_sla', function ($join) {
                $join->on('sla.ticket_id', '=', 'latest_sla.ticket_id')
                    ->on('sla.id', '=', 'latest_sla.max_id');
            })
            ->select(
                'sla.ticket_id',
                'sla.responded_at',
                'sla.resolved_at',
                'sla.is_response_breached',
                'sla.is_resolution_breached'
            );

        return DB::query()
            ->fromSub($this->attributedTicketsQuery($normalizedFilters), 'attributed_tickets')
            ->leftJoinSub($latestSla, 'ticket_sla_tracking', function ($join) {
                $join->on('attributed_tickets.ticket_id', '=', 'ticket_sla_tracking.ticket_id');
            })
            ->leftJoin('csats', 'attributed_tickets.ticket_id', '=', 'csats.ticket_id')
            ->leftJoin('ticket_workload_assessments as twa', 'attributed_tickets.ticket_id', '=', 'twa.ticket_id')
            ->whereNotNull('attributed_tickets.responsible_admin_id')
            ->selectRaw("
                attributed_tickets.responsible_admin_id as responsible_admin_id,
                COUNT(attributed_tickets.ticket_id) as total_tickets,
                SUM(CASE WHEN attributed_tickets.normalized_status IN ('open', 'on_proses', 'pending', 'need_revision', 'waiting_approval') THEN 1 ELSE 0 END) as active_tickets,
                SUM(CASE WHEN attributed_tickets.normalized_status IN ('solve', 'selesai') THEN 1 ELSE 0 END) as solved_tickets,
                SUM(CASE WHEN attributed_tickets.normalized_status IN ('reject', 'dibatalkan') THEN 1 ELSE 0 END) as rejected_tickets,
                SUM(CASE WHEN attributed_tickets.normalized_status = 'open' THEN 1 ELSE 0 END) as open_tickets,
                SUM(CASE WHEN ticket_sla_tracking.responded_at IS NOT NULL THEN 1 ELSE 0 END) as total_responded,
                SUM(CASE WHEN ticket_sla_tracking.resolved_at IS NOT NULL THEN 1 ELSE 0 END) as total_resolved,
                SUM(CASE WHEN ticket_sla_tracking.is_response_breached = 1 THEN 1 ELSE 0 END) as response_breaches,
                SUM(CASE WHEN ticket_sla_tracking.is_resolution_breached = 1 THEN 1 ELSE 0 END) as resolution_breaches,
                COALESCE(SUM(csats.rating), 0) as rating_sum,
                COUNT(csats.id) as total_reviews,
                COUNT(twa.id) as workload_assessed_count,
                COALESCE(SUM(twa.score), 0) as workload_score_sum,
                SUM(CASE WHEN twa.score >= 4 THEN 1 ELSE 0 END) as workload_heavy_count,
                COALESCE(SUM(twa.effort_hours), 0) as workload_effort_hours
            ")
            ->groupBy('attributed_tickets.responsible_admin_id')
            ->get()
            ->keyBy('responsible_admin_id');
    }

    /**
     * Resolve each filtered ticket to a single responsible_admin_id:
     * - Solved ('solve', 'selesai'): assigned_admin_id first; if unassigned, fallback to latest admin solve/selesai log (highest ticket_logs.id).
     * - Rejected/cancelled ('reject', 'dibatalkan'): strictly assigned_admin_id (unassigned rejected/cancelled tickets are excluded).
     * - Active ('open', 'on_proses', 'pending', 'need_revision', 'waiting_approval'): strictly assigned_admin_id.
     *
     * @param  array<string, mixed>  $normalizedFilters
     */
    public function attributedTicketsQuery(array $normalizedFilters): QueryBuilder
    {
        $latestSolveLogIds = DB::table('ticket_logs')
            ->selectRaw('ticket_id, MAX(id) as max_id')
            ->whereRaw("LOWER(aksi) IN ('solve', 'selesai')")
            ->whereNotNull('admin_id')
            ->groupBy('ticket_id');

        $latestSolveLogs = DB::table('ticket_logs as solve_log')
            ->joinSub($latestSolveLogIds, 'latest_solve', function ($join) {
                $join->on('solve_log.ticket_id', '=', 'latest_solve.ticket_id')
                    ->on('solve_log.id', '=', 'latest_solve.max_id');
            })
            ->select('solve_log.ticket_id', 'solve_log.admin_id as resolver_admin_id');

        $query = DB::table('tickets')
            ->leftJoinSub($latestSolveLogs, 'latest_solve_logs', function ($join) {
                $join->on('tickets.id', '=', 'latest_solve_logs.ticket_id');
            });

        $this->applyPeriodDateFilters($query, 'tickets.created_at', $normalizedFilters, true);

        if (! empty($normalizedFilters['unit_id'])) {
            $query->where('tickets.unit_id', $normalizedFilters['unit_id']);
        }
        if (! empty($normalizedFilters['sub_unit_id'])) {
            $query->where('tickets.sub_unit_id', $normalizedFilters['sub_unit_id']);
        }

        return $query->selectRaw("
            tickets.id as ticket_id,
            LOWER(tickets.status) as normalized_status,
            CASE
                WHEN LOWER(tickets.status) IN ('solve', 'selesai') THEN COALESCE(tickets.assigned_admin_id, latest_solve_logs.resolver_admin_id)
                WHEN LOWER(tickets.status) IN ('reject', 'dibatalkan') THEN tickets.assigned_admin_id
                WHEN LOWER(tickets.status) IN ('open', 'on_proses', 'pending', 'need_revision', 'waiting_approval') THEN tickets.assigned_admin_id
                ELSE NULL
            END as responsible_admin_id
        ");
    }

    /**
     * Aggregate external publication counts across ALL platforms per matched admin and unmatched authors for the selected period.
     *
     * @param  array<string, mixed>  $normalizedFilters
     * @return array<string, mixed>
     */
    private function aggregateExternalPublications(array $normalizedFilters): array
    {
        $query = DB::table('external_publications');

        $this->applyPeriodDateFilters($query, 'published_at', $normalizedFilters, false);

        $rows = $query
            ->selectRaw("
                matched_admin_id,
                source,
                category,
                normalized_author_name,
                MAX(author_name) as author_name,
                COUNT(*) as total_publications,
                MAX(published_at) as latest_published_at,
                MAX(synced_at) as last_synced_at
            ")
            ->groupBy('matched_admin_id', 'source', 'category', 'normalized_author_name')
            ->get();

        $byAdmin = [];
        $unmatchedAuthorsMap = [];
        $sourcesMap = [];
        $total = 0;
        $berita = 0;
        $artikel = 0;
        $matched = 0;
        $unmatched = 0;
        $maxSyncedAt = null;

        foreach ($rows as $row) {
            $count = (int) ($row->total_publications ?? 0);
            $sourceKey = (string) ($row->source ?? ExternalPublication::SOURCE_ALAZHARPEDULI);
            $sourceLabel = ExternalPublication::sourceLabel($sourceKey);
            $categoryName = trim((string) ($row->category ?? '')) ?: 'Lainnya';
            $categoryLower = mb_strtolower($categoryName, 'UTF-8');

            $total += $count;
            if ($categoryLower === 'berita') {
                $berita += $count;
            } elseif ($categoryLower === 'artikel') {
                $artikel += $count;
            }

            if ($row->last_synced_at !== null && ($maxSyncedAt === null || (string) $row->last_synced_at > $maxSyncedAt)) {
                $maxSyncedAt = (string) $row->last_synced_at;
            }

            if (! isset($sourcesMap[$sourceKey])) {
                $sourcesMap[$sourceKey] = [
                    'source' => $sourceKey,
                    'label' => $sourceLabel,
                    'total' => 0,
                    'matched' => 0,
                    'unmatched' => 0,
                    'categories' => [],
                ];
            }
            $sourcesMap[$sourceKey]['total'] += $count;
            $sourcesMap[$sourceKey]['categories'][$categoryName] = ($sourcesMap[$sourceKey]['categories'][$categoryName] ?? 0) + $count;

            if ($row->matched_admin_id !== null) {
                $adminId = (int) $row->matched_admin_id;
                $matched += $count;
                $sourcesMap[$sourceKey]['matched'] += $count;

                if (! isset($byAdmin[$adminId])) {
                    $byAdmin[$adminId] = [
                        'total' => 0,
                        'berita' => 0,
                        'artikel' => 0,
                        'by_source' => [],
                    ];
                }

                $byAdmin[$adminId]['total'] += $count;
                if ($categoryLower === 'berita') {
                    $byAdmin[$adminId]['berita'] += $count;
                } elseif ($categoryLower === 'artikel') {
                    $byAdmin[$adminId]['artikel'] += $count;
                }

                if (! isset($byAdmin[$adminId]['by_source'][$sourceKey])) {
                    $byAdmin[$adminId]['by_source'][$sourceKey] = [
                        'source' => $sourceKey,
                        'label' => $sourceLabel,
                        'total' => 0,
                        'categories' => [],
                    ];
                }

                $byAdmin[$adminId]['by_source'][$sourceKey]['total'] += $count;
                $byAdmin[$adminId]['by_source'][$sourceKey]['categories'][$categoryName] =
                    ($byAdmin[$adminId]['by_source'][$sourceKey]['categories'][$categoryName] ?? 0) + $count;
            } else {
                $unmatched += $count;
                $sourcesMap[$sourceKey]['unmatched'] += $count;

                if ($row->normalized_author_name !== null && $row->author_name !== null) {
                    $authorKey = $sourceKey . '|' . (string) $row->normalized_author_name;
                    if (! isset($unmatchedAuthorsMap[$authorKey])) {
                        $unmatchedAuthorsMap[$authorKey] = [
                            'source' => $sourceKey,
                            'source_label' => $sourceLabel,
                            'author_name' => (string) $row->author_name,
                            'normalized_author_name' => (string) $row->normalized_author_name,
                            'total' => 0,
                            'berita' => 0,
                            'artikel' => 0,
                            'latest_published_at' => null,
                        ];
                    }

                    $unmatchedAuthorsMap[$authorKey]['total'] += $count;
                    if ($categoryLower === 'berita') {
                        $unmatchedAuthorsMap[$authorKey]['berita'] += $count;
                    } elseif ($categoryLower === 'artikel') {
                        $unmatchedAuthorsMap[$authorKey]['artikel'] += $count;
                    }

                    $pubDate = $row->latest_published_at ? (string) $row->latest_published_at : null;
                    if ($pubDate !== null && ($unmatchedAuthorsMap[$authorKey]['latest_published_at'] === null || $pubDate > $unmatchedAuthorsMap[$authorKey]['latest_published_at'])) {
                        $unmatchedAuthorsMap[$authorKey]['latest_published_at'] = $pubDate;
                    }
                }
            }
        }

        foreach ($byAdmin as $adminId => $adminExt) {
            $sourcesList = array_values($adminExt['by_source']);
            usort($sourcesList, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcasecmp($a['label'], $b['label']));
            $byAdmin[$adminId]['by_source'] = $sourcesList;
        }

        $sourcesListAll = array_values($sourcesMap);
        usort($sourcesListAll, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcasecmp($a['label'], $b['label']));

        $unmatchedAuthors = array_values($unmatchedAuthorsMap);
        usort($unmatchedAuthors, static function (array $a, array $b): int {
            return ($b['total'] <=> $a['total'])
                ?: strcasecmp($a['author_name'], $b['author_name']);
        });

        $lastSyncedIso = null;
        if ($maxSyncedAt !== null) {
            try {
                $lastSyncedIso = Carbon::parse($maxSyncedAt)->toIso8601String();
            } catch (\Throwable) {
                $lastSyncedIso = $maxSyncedAt;
            }
        }

        return [
            'by_admin' => $byAdmin,
            'summary' => [
                'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
                'total' => $total,
                'berita' => $berita,
                'artikel' => $artikel,
                'matched' => $matched,
                'unmatched' => $unmatched,
                'last_synced_at' => $lastSyncedIso,
                'unmatched_authors' => $unmatchedAuthors,
                'sources' => $sourcesListAll,
            ],
        ];
    }

    /**
     * Apply period filters uniformly to either a DATETIME column (tickets.created_at) or DATE column (published_at).
     *
     * @param  array<string, mixed>  $normalizedFilters
     */
    private function applyPeriodDateFilters(QueryBuilderContract $query, string $column, array $normalizedFilters, bool $isDateTime): void
    {
        $dateFrom = $normalizedFilters['date_from'] ?? null;
        $dateTo = $normalizedFilters['date_to'] ?? null;
        $year = $normalizedFilters['year'] ?? null;
        $month = $normalizedFilters['month'] ?? null;

        if ($dateFrom && $dateTo) {
            $query->whereBetween(
                $column,
                $isDateTime ? [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'] : [$dateFrom, $dateTo]
            );

            return;
        }

        if ($dateFrom || $dateTo) {
            if ($dateFrom) {
                $query->where($column, '>=', $isDateTime ? ($dateFrom . ' 00:00:00') : $dateFrom);
            }
            if ($dateTo) {
                $query->where($column, '<=', $isDateTime ? ($dateTo . ' 23:59:59') : $dateTo);
            }

            return;
        }

        if ($year !== null && strtolower((string) $year) !== 'all') {
            $query->whereYear($column, $year);
        }
        if ($month !== null && strtolower((string) $month) !== 'all') {
            $query->whereMonth($column, $month);
        }
    }

    /**
     * Evaluate transparent status ("Keberatan" vs "Mantap") for an individual operator against team benchmarks.
     *
     * @param  array<string, mixed>  $metrics
     * @param  array<string, mixed>  $benchmark
     * @return array{
     *     status_key: string,
     *     label: string,
     *     tone: string,
     *     summary_text: string,
     *     reasons: array<int, string>
     * }
     */
    public function evaluateOperatorStatus(array $metrics, array $benchmark): array
    {
        $total = (int) ($metrics['total_tickets'] ?? 0);
        $active = (int) ($metrics['active_tickets'] ?? 0);
        $solved = (int) ($metrics['solved_tickets'] ?? 0);
        $rejected = (int) ($metrics['rejected_tickets'] ?? 0);
        $sla = isset($metrics['resolution_compliance']) && $metrics['resolution_compliance'] !== null
            ? (float) $metrics['resolution_compliance']
            : null;
        $totalBreaches = (int) ($metrics['total_breaches'] ?? 0);
        $rating = isset($metrics['avg_rating']) && $metrics['avg_rating'] !== null
            ? (float) $metrics['avg_rating']
            : null;
        $totalReviews = (int) ($metrics['total_reviews'] ?? 0);
        $workloadAvg = isset($metrics['workload_avg_score']) && $metrics['workload_avg_score'] !== null
            ? (float) $metrics['workload_avg_score']
            : null;
        $heavyCount = (int) ($metrics['workload_heavy_count'] ?? 0);
        $effortHours = round((float) ($metrics['workload_effort_hours'] ?? 0), 1);
        $external = (int) ($metrics['external_publications'] ?? 0);
        $externalSourcesCount = (int) ($metrics['external_sources_count'] ?? 0);
        $liveActive = (int) ($metrics['live_active'] ?? 0);
        $liveQueue = (int) ($metrics['live_queue'] ?? 0);

        $teamAvgActive = (float) ($benchmark['team_avg_active'] ?? 0);
        $teamAvgSolved = (float) ($benchmark['team_avg_solved'] ?? 0);
        $teamAvgExternal = (float) ($benchmark['team_avg_external'] ?? 0);

        if ($total === 0 && $external === 0 && $liveActive === 0 && $liveQueue === 0) {
            return [
                'status_key' => 'idle',
                'label' => 'Belum Ada Aktivitas',
                'tone' => 'slate',
                'summary_text' => 'Belum ada tiket atau output platform eksternal yang tercatat pada periode ini.',
                'reasons' => ['0 tiket tertangani dan 0 aktivitas platform eksternal pada filter aktif.'],
            ];
        }

        $overloadReasons = [];
        if ($active >= 5) {
            $overloadReasons[] = "Menangani {$active} tiket aktif sekaligus (ambang beban tinggi >= 5).";
        }
        if ($liveQueue >= 3) {
            $overloadReasons[] = "Terdapat {$liveQueue} tiket di antrean kerja live yang menunggu giliran.";
        }
        if ($active >= 3 && $teamAvgActive > 0 && $active >= (int) ceil($teamAvgActive * 1.5)) {
            $overloadReasons[] = "Tiket aktif ({$active}) melebihi 1,5x rata-rata tim ({$teamAvgActive}).";
        }
        if ($workloadAvg !== null && $workloadAvg >= 4.0 && ($active >= 2 || $heavyCount >= 3)) {
            $overloadReasons[] = "Skor beban kerja koordinator tinggi: {$workloadAvg}/5 ({$heavyCount} tiket berat, {$effortHours} jam).";
        }
        if ($active >= 3 && $sla !== null && $sla < 80.0) {
            $overloadReasons[] = "Tekanan {$active} tiket aktif disertai kepatuhan SLA turun ke {$sla}% (< 80%).";
        }

        if (! empty($overloadReasons)) {
            if (($sla === null || $sla >= 90.0) && ($rating === null || $rating >= 4.5) && ($solved > 0 || $totalReviews > 0)) {
                $overloadReasons[] = 'Kualitas layanan tetap terjaga baik — pertimbangkan redistribusi antrean agar beban lebih seimbang.';
            } elseif ($solved > 0) {
                $overloadReasons[] = "Capaian periode ini: {$solved} tiket selesai" . ($external > 0 ? " dan {$external} output eksternal." : '.');
            }

            return [
                'status_key' => 'overloaded',
                'label' => 'Beban Tinggi (Keberatan)',
                'tone' => 'rose',
                'summary_text' => 'Beban kerja individu tergolong tinggi dibandingkan kapasitas normal dan rata-rata tim. Pertimbangkan pemerataan tugas.',
                'reasons' => $overloadReasons,
            ];
        }

        $attentionReasons = [];
        if ($sla !== null && $sla < 80.0) {
            $attentionReasons[] = "Kepatuhan SLA penyelesaian {$sla}% (di bawah target minimal 80%).";
        }
        if ($rating !== null && $rating < 3.8) {
            $attentionReasons[] = "Rating CSAT rata-rata {$rating}/5.0 dari {$totalReviews} ulasan (di bawah 3,8).";
        }
        if ($totalBreaches >= 3) {
            $attentionReasons[] = "Tercatat {$totalBreaches} pelanggaran SLA pada periode ini.";
        }
        if ($rejected >= 3 && $rejected > $solved) {
            $attentionReasons[] = "Jumlah tiket ditolak/batal ({$rejected}) melampaui tiket selesai ({$solved}).";
        }

        if (! empty($attentionReasons)) {
            if ($solved > 0 || $external > 0) {
                $attentionReasons[] = "Volume periode ini: {$solved} tiket selesai" . ($external > 0 ? ", {$external} output eksternal." : '.');
            }

            return [
                'status_key' => 'needs_attention',
                'label' => 'Perlu Perhatian',
                'tone' => 'amber',
                'summary_text' => 'Ada indikator ketepatan SLA atau kepuasan pengguna di bawah target yang perlu ditindaklanjuti.',
                'reasons' => $attentionReasons,
            ];
        }

        $hasStrongTicketVolume = $solved >= 3 || ($solved >= 1 && $teamAvgSolved > 0 && $solved >= $teamAvgSolved);
        $hasStrongExternalVolume = $external >= 5 || ($external >= 2 && $teamAvgExternal > 0 && $external >= $teamAvgExternal);
        $goodSla = $sla === null || $sla >= 90.0;
        $goodCsat = $rating === null || $rating >= 4.5;
        $hasVerifiedSignal = $sla !== null || $rating !== null || $solved >= 3 || $external >= 5;

        if (($hasStrongTicketVolume || $hasStrongExternalVolume) && $goodSla && $goodCsat && $hasVerifiedSignal) {
            $starReasons = [];
            if ($solved > 0) {
                $starReasons[] = "Menyelesaikan {$solved} tiket" . ($teamAvgSolved > 0 ? " (rata-rata tim {$teamAvgSolved})." : '.');
            }
            if ($sla !== null) {
                $starReasons[] = "Kepatuhan SLA penyelesaian sangat baik: {$sla}% ({$totalBreaches} pelanggaran).";
            }
            if ($rating !== null) {
                $starReasons[] = "Skor CSAT unggul: {$rating}/5.0 dari {$totalReviews} ulasan.";
            }
            if ($workloadAvg !== null) {
                $starReasons[] = "Rata-rata skor beban {$workloadAvg}/5 ({$effortHours} jam upaya tercatat).";
            }
            if ($external > 0) {
                $platformNote = $externalSourcesCount > 0 ? " lintas {$externalSourcesCount} platform" : '';
                $starReasons[] = "Kontribusi eksternal aktif: {$external} output{$platformNote}.";
            }

            return [
                'status_key' => 'star',
                'label' => 'Performa Unggul (Mantap)',
                'tone' => 'emerald',
                'summary_text' => 'Produktivitas tinggi disertai kepatuhan SLA, kepuasan pengguna (CSAT), dan/atau output eksternal yang sangat baik.',
                'reasons' => $starReasons,
            ];
        }

        $balancedReasons = [
            "Menangani {$active} tiket aktif dan {$solved} tiket selesai" . ($total > 0 ? " (total {$total} tiket)." : '.'),
        ];
        if ($sla !== null) {
            $balancedReasons[] = "Kepatuhan SLA penyelesaian {$sla}% ({$totalBreaches} pelanggaran).";
        }
        if ($rating !== null) {
            $balancedReasons[] = "Rating CSAT {$rating}/5.0 ({$totalReviews} ulasan).";
        }
        if ($external > 0) {
            $balancedReasons[] = "Output platform eksternal: {$external} publikasi/aktivitas.";
        }
        if ($workloadAvg !== null) {
            $balancedReasons[] = "Rata-rata skor beban koordinator {$workloadAvg}/5 ({$effortHours} jam).";
        }

        return [
            'status_key' => 'balanced',
            'label' => 'Stabil / Terkendali',
            'tone' => 'sky',
            'summary_text' => 'Beban kerja dan capaian layanan berada pada tingkat wajar dan terkendali.',
            'reasons' => $balancedReasons,
        ];
    }

    /**
     * Build comprehensive per-individual performance profile, workload, live queue, SLA, CSAT, and multi-platform KPIs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildOperatorDetail(Admin $admin, array $filters): array
    {
        $normalizedFilters = $this->normalizeFilters($filters);
        $admin->loadMissing(['roles:id,name', 'units:id,nama_unit', 'subUnits:id,nama_layanan']);

        $teamReport = $this->buildReport(array_merge($normalizedFilters, ['search' => null]));
        $teamSummary = $teamReport['summary'];
        $teamOperators = $teamReport['operators'];

        $activeBaseCount = max(1, (int) ($teamSummary['activeOperators'] ?? 0));
        $externalContributors = $teamOperators->filter(fn (array $o) => ($o['external_publications'] ?? 0) > 0)->count();

        $totalWorkloadWeight = 0;
        $weightedWorkloadScoreSum = 0.0;
        foreach ($teamOperators as $op) {
            $assessed = (int) ($op['workload_assessed_count'] ?? 0);
            if ($assessed > 0 && $op['workload_avg_score'] !== null) {
                $totalWorkloadWeight += $assessed;
                $weightedWorkloadScoreSum += (float) $op['workload_avg_score'] * $assessed;
            }
        }

        $teamBenchmark = [
            'team_avg_active' => (int) $teamSummary['activeOperators'] > 0
                ? round(((int) $teamSummary['totalActive']) / $activeBaseCount, 1)
                : 0.0,
            'team_avg_solved' => (int) $teamSummary['activeOperators'] > 0
                ? round(((int) $teamSummary['totalSolved']) / $activeBaseCount, 1)
                : 0.0,
            'team_avg_external' => (int) $teamSummary['totalExternalPublications'] > 0
                ? round(((int) $teamSummary['totalExternalPublications']) / max(1, $externalContributors ?: $activeBaseCount), 1)
                : 0.0,
            'team_avg_compliance' => $teamSummary['avgCompliance'],
            'team_avg_rating' => ((float) ($teamSummary['overallAvgRating'] ?? 0)) > 0
                ? (float) $teamSummary['overallAvgRating']
                : null,
            'team_avg_workload_score' => $totalWorkloadWeight > 0
                ? round($weightedWorkloadScoreSum / $totalWorkloadWeight, 2)
                : null,
            'active_operators' => (int) ($teamSummary['activeOperators'] ?? 0),
            'total_operators' => (int) ($teamSummary['totalOperators'] ?? 0),
        ];

        $attributedIds = DB::query()
            ->fromSub($this->attributedTicketsQuery($normalizedFilters), 'attributed_tickets')
            ->where('attributed_tickets.responsible_admin_id', $admin->id)
            ->pluck('attributed_tickets.ticket_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $tickets = collect();
        $latestSlaByTicket = collect();
        $csatRows = collect();

        if (! empty($attributedIds)) {
            $tickets = Ticket::query()
                ->whereIn('id', $attributedIds)
                ->with([
                    'unit:id,nama_unit',
                    'subUnit:id,unit_id,nama_layanan',
                    'subUnit.unit:id,nama_unit',
                    'user:id,name,username,divisi_id',
                    'user.divisi:id,nama_divisi',
                    'createdByAdmin:id,name,username',
                    'workloadAssessment.assessor:id,name,username',
                ])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get();

            $latestSlaIds = DB::table('ticket_sla_tracking')
                ->whereIn('ticket_id', $attributedIds)
                ->selectRaw('ticket_id, MAX(id) as max_id')
                ->groupBy('ticket_id')
                ->pluck('max_id');

            if ($latestSlaIds->isNotEmpty()) {
                $latestSlaByTicket = TicketSlaTracking::query()
                    ->whereIn('id', $latestSlaIds)
                    ->get()
                    ->keyBy('ticket_id');
            }

            $csatRows = Csat::query()
                ->whereIn('ticket_id', $attributedIds)
                ->get(['id', 'ticket_id', 'rating']);
        }

        $activeCount = 0;
        $solvedCount = 0;
        $rejectedCount = 0;
        $openCount = 0;
        $onProsesCount = 0;
        $pendingCount = 0;
        $needRevisionCount = 0;
        $waitingApprovalCount = 0;
        $revisionTotal = 0;
        $revisedTicketsCount = 0;

        $priorityCounts = [
            'Urgen' => 0,
            'Tinggi' => 0,
            'Sedang' => 0,
            'Rendah' => 0,
        ];
        $statusBuckets = [
            'open' => ['key' => 'open', 'label' => 'Baru', 'count' => 0],
            'on_proses' => ['key' => 'on_proses', 'label' => 'Diproses', 'count' => 0],
            'pending' => ['key' => 'pending', 'label' => 'Tertunda', 'count' => 0],
            'need_revision' => ['key' => 'need_revision', 'label' => 'Butuh Revisi', 'count' => 0],
            'waiting_approval' => ['key' => 'waiting_approval', 'label' => 'Menunggu Persetujuan', 'count' => 0],
            'solved' => ['key' => 'solved', 'label' => 'Selesai', 'count' => 0],
            'rejected' => ['key' => 'rejected', 'label' => 'Ditolak / Batal', 'count' => 0],
        ];
        $serviceMap = [];

        $totalResponded = 0;
        $responseBreaches = 0;
        $totalResolved = 0;
        $resolutionBreaches = 0;
        $responseDurations = [];
        $resolutionDurations = [];

        $assessedCount = 0;
        $scoreSum = 0;
        $heavyCount = 0;
        $effortHoursTotal = 0.0;
        $scoreDistribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $workloadNotes = [];

        $csatByTicket = $csatRows->keyBy('ticket_id');
        $ticketList = [];

        foreach ($tickets as $ticket) {
            $statusLower = strtolower((string) $ticket->status);
            $revisions = (int) ($ticket->revision_count ?? 0);
            $revisionTotal += $revisions;
            if ($revisions > 0) {
                $revisedTicketsCount++;
            }

            if (in_array($statusLower, self::ACTIVE_STATUSES, true)) {
                $activeCount++;
                if ($statusLower === 'open') {
                    $openCount++;
                    $statusBuckets['open']['count']++;
                } elseif ($statusLower === 'on_proses') {
                    $onProsesCount++;
                    $statusBuckets['on_proses']['count']++;
                } elseif ($statusLower === 'pending') {
                    $pendingCount++;
                    $statusBuckets['pending']['count']++;
                } elseif ($statusLower === 'need_revision') {
                    $needRevisionCount++;
                    $statusBuckets['need_revision']['count']++;
                } elseif ($statusLower === 'waiting_approval') {
                    $waitingApprovalCount++;
                    $statusBuckets['waiting_approval']['count']++;
                }
            } elseif (in_array($statusLower, self::SOLVED_STATUSES, true)) {
                $solvedCount++;
                $statusBuckets['solved']['count']++;
            } elseif (in_array($statusLower, self::REJECTED_STATUSES, true)) {
                $rejectedCount++;
                $statusBuckets['rejected']['count']++;
            }

            $priorityLabel = $this->normalizePriorityLabel($ticket->priority);
            $priorityCounts[$priorityLabel] = ($priorityCounts[$priorityLabel] ?? 0) + 1;

            /** @var TicketSlaTracking|null $sla */
            $sla = $latestSlaByTicket->get($ticket->id);
            $isRespBreached = false;
            $isResBreached = false;
            $slaState = 'none';

            if ($sla) {
                $isRespBreached = (bool) $sla->is_response_breached;
                $isResBreached = (bool) $sla->is_resolution_breached;

                if ($sla->responded_at !== null) {
                    $totalResponded++;
                    if ($isRespBreached) {
                        $responseBreaches++;
                    }
                    if ($ticket->created_at && $sla->responded_at->gte($ticket->created_at)) {
                        $responseDurations[] = (int) $ticket->created_at->diffInMinutes($sla->responded_at);
                    }
                }

                if ($sla->resolved_at !== null) {
                    $totalResolved++;
                    if ($isResBreached) {
                        $resolutionBreaches++;
                    }
                    if ($ticket->created_at && $sla->resolved_at->gte($ticket->created_at)) {
                        $rawMinutes = (int) $ticket->created_at->diffInMinutes($sla->resolved_at);
                        $resolutionDurations[] = max(0, $rawMinutes - (int) ($sla->total_paused_minutes ?? 0));
                    }
                }

                if ($isRespBreached || $isResBreached) {
                    $slaState = 'breached';
                } elseif ($sla->resolved_at !== null) {
                    $slaState = 'on_time';
                } elseif ($sla->paused_at !== null) {
                    $slaState = 'paused';
                } else {
                    $slaState = 'in_progress';
                }
            }

            $assessment = $ticket->workloadAssessment;
            $workloadScore = $assessment?->score;
            $workloadEffort = $assessment?->effort_hours !== null ? (float) $assessment->effort_hours : null;

            if ($assessment && $workloadScore !== null) {
                $assessedCount++;
                $scoreInt = max(1, min(5, (int) $workloadScore));
                $scoreSum += $scoreInt;
                $scoreDistribution[$scoreInt] = ($scoreDistribution[$scoreInt] ?? 0) + 1;
                if ($scoreInt >= 4) {
                    $heavyCount++;
                }
                if ($workloadEffort !== null) {
                    $effortHoursTotal += $workloadEffort;
                }

                if (count($workloadNotes) < 10 && (trim((string) ($assessment->note ?? '')) !== '' || $scoreInt >= 4 || ($workloadEffort ?? 0) > 0)) {
                    $workloadNotes[] = [
                        'ticket_id' => (int) $ticket->id,
                        'formatted_id' => $ticket->formatted_id,
                        'ticket_title' => $ticket->judul,
                        'score' => $scoreInt,
                        'effort_hours' => $workloadEffort,
                        'note' => $assessment->note,
                        'assessor_name' => $assessment->assessor?->name ?? $assessment->assessor?->username ?? 'Koordinator',
                        'assessed_at' => $assessment->updated_at?->format('d M Y'),
                    ];
                }
            }

            $unitNama = $ticket->subUnit?->unit?->nama_unit ?? $ticket->unit?->nama_unit ?? '-';
            $layananNama = $ticket->subUnit?->nama_layanan ?? 'Lainnya';
            $serviceKey = $unitNama . '||' . $layananNama;
            if (! isset($serviceMap[$serviceKey])) {
                $serviceMap[$serviceKey] = [
                    'unit' => $unitNama,
                    'service' => $layananNama,
                    'total' => 0,
                    'active' => 0,
                    'solved' => 0,
                    '_score_sum' => 0,
                    '_score_count' => 0,
                ];
            }
            $serviceMap[$serviceKey]['total']++;
            if (in_array($statusLower, self::ACTIVE_STATUSES, true)) {
                $serviceMap[$serviceKey]['active']++;
            } elseif (in_array($statusLower, self::SOLVED_STATUSES, true)) {
                $serviceMap[$serviceKey]['solved']++;
            }
            if ($workloadScore !== null) {
                $serviceMap[$serviceKey]['_score_sum'] += (int) $workloadScore;
                $serviceMap[$serviceKey]['_score_count']++;
            }

            if (count($ticketList) < 150) {
                $csatRecord = $csatByTicket->get($ticket->id);
                $requesterName = $ticket->user?->name
                    ?? $ticket->user?->username
                    ?? $ticket->createdByAdmin?->name
                    ?? $ticket->createdByAdmin?->username
                    ?? 'Pemohon';

                $ticketList[] = [
                    'id' => (int) $ticket->id,
                    'formatted_id' => $ticket->formatted_id,
                    'title' => $ticket->judul,
                    'unit_nama' => $unitNama,
                    'layanan_nama' => $layananNama,
                    'requester_name' => $requesterName,
                    'divisi_nama' => $ticket->user?->divisi?->nama_divisi ?? '-',
                    'status' => (string) $ticket->status,
                    'normalized_status' => $statusLower,
                    'priority' => $priorityLabel,
                    'revision_count' => $revisions,
                    'created_at' => $ticket->created_at?->format('Y-m-d H:i'),
                    'created_at_label' => $ticket->created_at?->format('d M Y H:i') ?? '-',
                    'sla_status' => $slaState,
                    'is_response_breached' => $isRespBreached,
                    'is_resolution_breached' => $isResBreached,
                    'workload_score' => $workloadScore,
                    'workload_effort_hours' => $workloadEffort,
                    'csat_rating' => $csatRecord?->rating !== null ? (int) $csatRecord->rating : null,
                ];
            }
        }

        $totalTickets = $tickets->count();
        $responseCompliance = $totalResponded > 0
            ? round((max(0, $totalResponded - $responseBreaches) / $totalResponded) * 100, 1)
            : null;
        $resolutionCompliance = $totalResolved > 0
            ? round((max(0, $totalResolved - $resolutionBreaches) / $totalResolved) * 100, 1)
            : null;
        $avgResponseMinutes = ! empty($responseDurations)
            ? (int) round(array_sum($responseDurations) / count($responseDurations))
            : null;
        $avgResolutionMinutes = ! empty($resolutionDurations)
            ? (int) round(array_sum($resolutionDurations) / count($resolutionDurations))
            : null;

        $workloadAvgScore = $assessedCount > 0 ? round($scoreSum / $assessedCount, 2) : null;
        $workloadEffortTotal = round($effortHoursTotal, 2);

        $ratingDistribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $ratingSum = 0;
        $totalReviews = $csatRows->count();
        foreach ($csatRows as $csatRow) {
            $star = max(1, min(5, (int) $csatRow->rating));
            $ratingDistribution[$star] = ($ratingDistribution[$star] ?? 0) + 1;
            $ratingSum += $star;
        }
        $avgRating = $totalReviews > 0 ? round($ratingSum / $totalReviews, 2) : null;
        $reviewsList = $this->reviewsForAdmin($admin, $normalizedFilters, 100)->values()->all();

        $serviceList = array_values(array_map(static function (array $row): array {
            $avgScore = $row['_score_count'] > 0 ? round($row['_score_sum'] / $row['_score_count'], 2) : null;

            return [
                'unit' => $row['unit'],
                'service' => $row['service'],
                'total' => $row['total'],
                'active' => $row['active'],
                'solved' => $row['solved'],
                'avg_workload_score' => $avgScore,
            ];
        }, $serviceMap));
        usort($serviceList, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcasecmp($a['service'], $b['service']));

        $priorityList = [];
        foreach ($priorityCounts as $label => $count) {
            if ($count > 0 || in_array($label, ['Urgen', 'Tinggi', 'Sedang', 'Rendah'], true)) {
                $priorityList[] = ['label' => $label, 'count' => $count];
            }
        }

        $statusList = array_values(array_filter($statusBuckets, static fn (array $b): bool => $b['count'] > 0));

        $extQuery = ExternalPublication::query()
            ->where('matched_admin_id', $admin->id);
        $this->applyPeriodDateFilters($extQuery, 'published_at', $normalizedFilters, false);

        $externalModels = $extQuery
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        $externalBySourceMap = [];
        $externalItems = [];

        foreach ($externalModels as $extItem) {
            $sourceKey = (string) ($extItem->source ?? ExternalPublication::SOURCE_ALAZHARPEDULI);
            $sourceLabel = ExternalPublication::sourceLabel($sourceKey);
            $catLabel = trim((string) ($extItem->category ?? '')) ?: 'Lainnya';

            if (! isset($externalBySourceMap[$sourceKey])) {
                $externalBySourceMap[$sourceKey] = [
                    'source' => $sourceKey,
                    'label' => $sourceLabel,
                    'total' => 0,
                    'categories' => [],
                ];
            }
            $externalBySourceMap[$sourceKey]['total']++;
            $externalBySourceMap[$sourceKey]['categories'][$catLabel] =
                ($externalBySourceMap[$sourceKey]['categories'][$catLabel] ?? 0) + 1;

            if (count($externalItems) < 120) {
                $externalItems[] = [
                    'id' => (int) $extItem->id,
                    'source' => $sourceKey,
                    'source_label' => $sourceLabel,
                    'category' => $catLabel,
                    'title' => (string) $extItem->title,
                    'url' => (string) ($extItem->url ?? ''),
                    'excerpt' => $extItem->excerpt,
                    'author_name' => $extItem->author_name,
                    'published_at' => $extItem->published_at?->format('Y-m-d'),
                    'match_source' => $extItem->match_source,
                    'is_manual' => $extItem->match_source === ExternalPublication::MATCH_MANUAL,
                ];
            }
        }

        $externalBySource = array_values(array_map(static function (array $src): array {
            $catRows = [];
            foreach ($src['categories'] as $catName => $catCount) {
                $catRows[] = ['category' => $catName, 'count' => $catCount];
            }
            usort($catRows, static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: strcasecmp($a['category'], $b['category']));

            return [
                'source' => $src['source'],
                'label' => $src['label'],
                'total' => $src['total'],
                'categories' => $catRows,
            ];
        }, $externalBySourceMap));
        usort($externalBySource, static fn (array $a, array $b): int => ($b['total'] <=> $a['total']) ?: strcasecmp($a['label'], $b['label']));

        $externalTotal = $externalModels->count();
        $workQueue = TicketWorkQueue::payload((int) $admin->id);

        $evaluation = $this->evaluateOperatorStatus([
            'total_tickets' => $totalTickets,
            'active_tickets' => $activeCount,
            'solved_tickets' => $solvedCount,
            'rejected_tickets' => $rejectedCount,
            'total_resolved' => $totalResolved,
            'resolution_compliance' => $resolutionCompliance,
            'response_compliance' => $responseCompliance,
            'total_breaches' => $responseBreaches + $resolutionBreaches,
            'avg_rating' => $avgRating,
            'total_reviews' => $totalReviews,
            'workload_assessed_count' => $assessedCount,
            'workload_avg_score' => $workloadAvgScore,
            'workload_heavy_count' => $heavyCount,
            'workload_effort_hours' => $workloadEffortTotal,
            'external_publications' => $externalTotal,
            'external_sources_count' => count($externalBySource),
            'live_active' => $workQueue['active'] ? 1 : 0,
            'live_queue' => count($workQueue['queue']),
        ], $teamBenchmark);

        $trend = $this->buildActivityTrend($tickets, $externalModels, $normalizedFilters);

        $maxSolvedAxis = max(5, $solvedCount, (int) ceil($teamBenchmark['team_avg_solved'] * 2));
        $maxActiveAxis = max(5, $activeCount, (int) ceil($teamBenchmark['team_avg_active'] * 2));
        $maxExternalAxis = max(5, $externalTotal, (int) ceil($teamBenchmark['team_avg_external'] * 2));

        $benchmarkRadar = [
            'axes' => [
                ['name' => 'Kepatuhan SLA (%)', 'max' => 100, 'unit' => '%'],
                ['name' => 'Skor CSAT (/5)', 'max' => 5, 'unit' => '/5'],
                ['name' => 'Tiket Selesai', 'max' => $maxSolvedAxis, 'unit' => 'tiket'],
                ['name' => 'Beban Aktif', 'max' => $maxActiveAxis, 'unit' => 'tiket'],
                ['name' => 'Output Eksternal', 'max' => $maxExternalAxis, 'unit' => 'konten'],
            ],
            'individual' => [
                $resolutionCompliance ?? 0,
                $avgRating ?? 0,
                $solvedCount,
                $activeCount,
                $externalTotal,
            ],
            'team' => [
                $teamBenchmark['team_avg_compliance'] ?? 0,
                $teamBenchmark['team_avg_rating'] ?? 0,
                $teamBenchmark['team_avg_solved'],
                $teamBenchmark['team_avg_active'],
                $teamBenchmark['team_avg_external'],
            ],
            'individual_raw' => [
                'sla' => $resolutionCompliance,
                'csat' => $avgRating,
                'solved' => $solvedCount,
                'active' => $activeCount,
                'external' => $externalTotal,
            ],
            'team_raw' => [
                'sla' => $teamBenchmark['team_avg_compliance'],
                'csat' => $teamBenchmark['team_avg_rating'],
                'solved' => $teamBenchmark['team_avg_solved'],
                'active' => $teamBenchmark['team_avg_active'],
                'external' => $teamBenchmark['team_avg_external'],
            ],
        ];

        $operatorSwitcher = $teamOperators->map(fn (array $op): array => [
            'id' => (int) $op['id'],
            'name' => (string) $op['name'],
            'username' => (string) $op['username'],
            'active_tickets' => (int) $op['active_tickets'],
            'solved_tickets' => (int) $op['solved_tickets'],
            'external_publications' => (int) $op['external_publications'],
            'status_tone' => $op['performance_status']['tone'] ?? 'slate',
            'status_label' => $op['performance_status']['label'] ?? 'Stabil / Terkendali',
        ])->values()->all();

        return [
            'filters' => $normalizedFilters,
            'admin' => [
                'id' => (int) $admin->id,
                'name' => $admin->name,
                'username' => $admin->username,
                'email' => $admin->email,
                'no_wa' => $admin->no_wa,
                'avatar_path' => $admin->avatar_path ?: ($admin->avatar ?? null),
                'avatar_url' => $this->resolveAvatarUrl($admin),
                'roles' => $admin->roles->pluck('name')->values()->all(),
                'units' => $admin->units->pluck('nama_unit')->values()->all(),
                'sub_units' => $admin->subUnits->pluck('nama_layanan')->values()->all(),
            ],
            'evaluation' => $evaluation,
            'teamBenchmark' => $teamBenchmark,
            'operatorSwitcher' => $operatorSwitcher,
            'ticketsSummary' => [
                'total' => $totalTickets,
                'active' => $activeCount,
                'solved' => $solvedCount,
                'rejected' => $rejectedCount,
                'open' => $openCount,
                'on_proses' => $onProsesCount,
                'pending' => $pendingCount,
                'need_revision' => $needRevisionCount,
                'waiting_approval' => $waitingApprovalCount,
                'revision_total' => $revisionTotal,
                'revised_tickets_count' => $revisedTicketsCount,
            ],
            'sla' => [
                'total_responded' => $totalResponded,
                'response_breaches' => $responseBreaches,
                'response_compliance' => $responseCompliance,
                'avg_response_minutes' => $avgResponseMinutes,
                'total_resolved' => $totalResolved,
                'resolution_breaches' => $resolutionBreaches,
                'resolution_compliance' => $resolutionCompliance,
                'avg_resolution_minutes' => $avgResolutionMinutes,
                'total_breaches' => $responseBreaches + $resolutionBreaches,
            ],
            'csat' => [
                'avg_rating' => $avgRating,
                'total_reviews' => $totalReviews,
                'rating_distribution' => $ratingDistribution,
                'reviews' => $reviewsList,
            ],
            'workload' => [
                'assessed_count' => $assessedCount,
                'unassessed_solved_count' => max(0, $solvedCount - $assessedCount),
                'avg_score' => $workloadAvgScore,
                'heavy_count' => $heavyCount,
                'total_effort_hours' => $workloadEffortTotal,
                'score_distribution' => $scoreDistribution,
                'recent_notes' => $workloadNotes,
            ],
            'queue' => $workQueue,
            'external' => [
                'total' => $externalTotal,
                'sources_count' => count($externalBySource),
                'by_source' => $externalBySource,
                'items' => $externalItems,
            ],
            'breakdowns' => [
                'by_status' => $statusList,
                'by_priority' => $priorityList,
                'by_service' => $serviceList,
            ],
            'trend' => $trend,
            'benchmarkRadar' => $benchmarkRadar,
            'tickets' => $ticketList,
        ];
    }

    private function normalizePriorityLabel(?string $raw): string
    {
        $clean = strtolower(trim((string) $raw));

        return match ($clean) {
            'urgen', 'urgent' => 'Urgen',
            'tinggi', 'high' => 'Tinggi',
            'sedang', 'normal', 'medium' => 'Sedang',
            'rendah', 'low' => 'Rendah',
            '' => 'Sedang',
            default => Str::headline($clean),
        };
    }

    /**
     * Build adaptive daily (when filtered to a single month or <= 62-day range) or monthly activity trend.
     *
     * @param  Collection<int, Ticket>  $tickets
     * @param  Collection<int, ExternalPublication>  $externalModels
     * @param  array<string, mixed>  $normalizedFilters
     * @return array{
     *     granularity: string,
     *     points: array<int, array{key: string, label: string, tickets_total: int, tickets_solved: int, tickets_active: int, external_total: int}>
     * }
     */
    private function buildActivityTrend(Collection $tickets, Collection $externalModels, array $normalizedFilters): array
    {
        $dateFrom = $normalizedFilters['date_from'] ?? null;
        $dateTo = $normalizedFilters['date_to'] ?? null;
        $year = $normalizedFilters['year'] ?? null;
        $month = $normalizedFilters['month'] ?? null;

        $granularity = 'monthly';
        $buckets = [];

        $initBucket = static fn (string $key, string $label): array => [
            'key' => $key,
            'label' => $label,
            'tickets_total' => 0,
            'tickets_solved' => 0,
            'tickets_active' => 0,
            'external_total' => 0,
        ];

        if ($dateFrom && $dateTo) {
            $from = Carbon::parse($dateFrom)->startOfDay();
            $to = Carbon::parse($dateTo)->startOfDay();
            if ($from->lte($to) && $from->diffInDays($to) <= 62) {
                $granularity = 'daily';
                $cursor = $from->copy();
                while ($cursor->lte($to)) {
                    $key = $cursor->format('Y-m-d');
                    $buckets[$key] = $initBucket($key, $cursor->format('d M'));
                    $cursor->addDay();
                }
            } elseif ($from->lte($to)) {
                $cursor = $from->copy()->startOfMonth();
                $endMonth = $to->copy()->startOfMonth();
                $guard = 0;
                while ($cursor->lte($endMonth) && $guard < 36) {
                    $key = $cursor->format('Y-m');
                    $buckets[$key] = $initBucket($key, $cursor->translatedFormat('M Y'));
                    $cursor->addMonth();
                    $guard++;
                }
            }
        } elseif ($year && ctype_digit((string) $year) && $month && ctype_digit((string) $month) && (int) $month >= 1 && (int) $month <= 12) {
            $granularity = 'daily';
            $start = Carbon::createFromDate((int) $year, (int) $month, 1)->startOfDay();
            $end = $start->copy()->endOfMonth()->startOfDay();
            $cursor = $start->copy();
            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = $initBucket($key, $cursor->format('d'));
                $cursor->addDay();
            }
        } elseif ($year && ctype_digit((string) $year)) {
            for ($m = 1; $m <= 12; $m++) {
                $dt = Carbon::createFromDate((int) $year, $m, 1);
                $key = $dt->format('Y-m');
                $buckets[$key] = $initBucket($key, $dt->translatedFormat('M'));
            }
        }

        foreach ($tickets as $ticket) {
            if (! $ticket->created_at) {
                continue;
            }
            $key = $granularity === 'daily'
                ? $ticket->created_at->format('Y-m-d')
                : $ticket->created_at->format('Y-m');

            if (! isset($buckets[$key])) {
                $label = $granularity === 'daily'
                    ? $ticket->created_at->format('d M')
                    : $ticket->created_at->translatedFormat('M Y');
                $buckets[$key] = $initBucket($key, $label);
            }

            $buckets[$key]['tickets_total']++;
            $statusLower = strtolower((string) $ticket->status);
            if (in_array($statusLower, self::SOLVED_STATUSES, true)) {
                $buckets[$key]['tickets_solved']++;
            } elseif (in_array($statusLower, self::ACTIVE_STATUSES, true)) {
                $buckets[$key]['tickets_active']++;
            }
        }

        foreach ($externalModels as $extItem) {
            if (! $extItem->published_at) {
                continue;
            }
            $key = $granularity === 'daily'
                ? $extItem->published_at->format('Y-m-d')
                : $extItem->published_at->format('Y-m');

            if (! isset($buckets[$key])) {
                $label = $granularity === 'daily'
                    ? $extItem->published_at->format('d M')
                    : $extItem->published_at->translatedFormat('M Y');
                $buckets[$key] = $initBucket($key, $label);
            }

            $buckets[$key]['external_total']++;
        }

        ksort($buckets);

        return [
            'granularity' => $granularity,
            'points' => array_values($buckets),
        ];
    }

    private function resolveAvatarUrl(Admin $admin): ?string
    {
        $raw = trim((string) ($admin->avatar_path ?: ($admin->avatar ?? '')));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }

        $clean = (string) preg_replace('#^/?storage/#i', '', ltrim($raw, '/'));
        if ($clean === '') {
            return null;
        }

        return '/storage/' . ltrim($clean, '/');
    }
}
