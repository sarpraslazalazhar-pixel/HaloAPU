<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketSlaTracking;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Tampilkan halaman utama Dashboard Admin beserta seluruh metrik & agregasi.
     */
    public function index(Request $request): Response
    {
        $admin = auth('admin')->user();
        $isSuperAdmin = $admin->hasRole(['superadmin', 'Super Admin']);
        $adminKey = $admin->id;
        // Batasi query berbasis DB::table / join ke tiket yang boleh diakses admin.
        $scope = fn ($q) => $isSuperAdmin
            ? $q
            : $q->whereIn('tickets.id', Ticket::query()->incomingFor($admin)->select('tickets.id'));

        // ── 1. Filter Bulan & Tahun ──
        // Tahun selalu terisi (default tahun berjalan) agar ringkasan tiket dihitung per tahun,
        // bukan akumulasi semua tahun. Bulan tetap opsional ("Semua Bulan" dalam tahun terpilih).
        $monthInput = (int) $request->input('month');
        $month = ($monthInput >= 1 && $monthInput <= 12) ? $monthInput : null;
        $year = $this->resolveYear($request);

        // ── 2. Ringkasan Status Tiket (Mengikuti filter bulan & tahun jika aktif) ──
        $baseQuery = Ticket::query()->incomingFor($admin);
        if ($year) {
            $baseQuery->whereYear('created_at', $year);
        }
        if ($month) {
            $baseQuery->whereMonth('created_at', $month);
        }

        $statusAggregates = (clone $baseQuery)->selectRaw('
            COUNT(*) as total_tickets,
            SUM(CASE WHEN status = "open" THEN 1 ELSE 0 END) as open_count,
            SUM(CASE WHEN status = "on_proses" THEN 1 ELSE 0 END) as on_proses_count,
            SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status IN ("solve", "selesai") THEN 1 ELSE 0 END) as solve_count,
            SUM(CASE WHEN status = "reject" THEN 1 ELSE 0 END) as reject_count
        ')->first();

        $totalTickets = (int) ($statusAggregates->total_tickets ?? 0);
        $statusCounts = [
            'open' => (int) ($statusAggregates->open_count ?? 0),
            'on_proses' => (int) ($statusAggregates->on_proses_count ?? 0),
            'pending' => (int) ($statusAggregates->pending_count ?? 0),
            'solve' => (int) ($statusAggregates->solve_count ?? 0),
            'reject' => (int) ($statusAggregates->reject_count ?? 0),
        ];

        // ── 3. Top 5 Pengaju Tiket (Mengikuti filter bulan & tahun jika aktif) ──
        $topUsersQuery = User::select('users.id', 'users.username', 'org_divisi.nama_divisi')
            ->selectRaw('COUNT(tickets.id) as total_tiket')
            ->join('tickets', 'users.id', '=', 'tickets.user_id')
            ->leftJoin('org_divisi', 'users.divisi_id', '=', 'org_divisi.id');
        $scope($topUsersQuery);

        if ($year) {
            $topUsersQuery->whereYear('tickets.created_at', $year);
        }
        if ($month) {
            $topUsersQuery->whereMonth('tickets.created_at', $month);
        }

        $topUsers = $topUsersQuery->groupBy('users.id', 'users.username', 'org_divisi.nama_divisi')
            ->orderByDesc('total_tiket')
            ->limit(5)
            ->get()
            ->map(fn($u) => [
                'id' => (int) $u->id,
                'username' => (string) ($u->username ?? '-'),
                'nama_divisi' => (string) ($u->nama_divisi ?? '-'),
                'total_tiket' => (int) $u->total_tiket,
            ])
            ->toArray();

        // ── 4. Tiket Perlu Ditindak Lanjuti (Open & Pending, ikut filter periode dashboard, maks 10) ──
        $followUpQuery = Ticket::query()->incomingFor($admin)
            ->whereIn('status', ['open', 'pending']);

        if ($year) {
            $followUpQuery->whereYear('created_at', $year);
        }
        if ($month) {
            $followUpQuery->whereMonth('created_at', $month);
        }

        // Hanya eager load kolom yang dibutuhkan UI; sub_unit distrukturkan konsisten untuk React
        $followUpTickets = $followUpQuery
            ->with([
                'user:id,username',
                'unit:id,nama_unit',
                'subUnit:id,unit_id,nama_layanan'
            ])
            ->latest()
            ->limit(10)
            ->get()
            ->map(function ($ticket) {
                return [
                    'id' => (int) $ticket->id,
                    'status' => (string) $ticket->status,
                    'created_at' => $ticket->created_at?->toIso8601String(),
                    'user' => $ticket->user ? [
                        'id' => (int) $ticket->user->id,
                        'username' => (string) $ticket->user->username,
                    ] : null,
                    'unit' => $ticket->unit ? [
                        'id' => (int) $ticket->unit->id,
                        'nama_unit' => (string) $ticket->unit->nama_unit,
                    ] : null,
                    'sub_unit' => $ticket->subUnit ? [
                        'id' => (int) $ticket->subUnit->id,
                        'nama_layanan' => (string) $ticket->subUnit->nama_layanan,
                    ] : null,
                ];
            })
            ->values()
            ->toArray();

        // ── 4b. Tiket yang Ditugaskan ke Saya (aktif, maks 10) ──
        $assignedToMeTickets = Ticket::query()
            ->where('assigned_admin_id', $admin->id)
            ->whereIn('status', ['open', 'pending', 'on_proses', 'need_revision'])
            ->with(['user:id,username', 'subUnit:id,nama_layanan'])
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($ticket) => [
                'id' => (int) $ticket->id,
                'status' => (string) $ticket->status,
                'source' => (string) ($ticket->source ?? 'web'),
                'created_at' => $ticket->created_at?->toIso8601String(),
                'user' => $ticket->user ? ['id' => (int) $ticket->user->id, 'username' => (string) $ticket->user->username] : null,
                'sub_unit' => $ticket->subUnit ? ['nama_layanan' => (string) $ticket->subUnit->nama_layanan] : null,
            ])
            ->values()
            ->toArray();

        // ── 5. Master Unit Aktif & Lookup Nama Unit ──
        if ($isSuperAdmin) {
            $unitsList = Unit::where('aktif', true)->orderBy('nama_unit')->get();
        } else {
            $unitsList = $admin->isCoordinator() && $admin->units()->exists()
                ? $admin->units()->where('aktif', true)->orderBy('nama_unit')->get()
                : Unit::whereIn('id', $admin->subUnits()->pluck('unit_id'))->where('aktif', true)->orderBy('nama_unit')->get();
            if ($unitsList->isEmpty()) {
                $unitsList = Unit::where('aktif', true)->orderBy('nama_unit')->get();
            }
        }
        $units = $unitsList->map(fn($u) => [
            'id' => (int) $u->id,
            'nama_unit' => (string) $u->nama_unit,
            'aktif' => (bool) $u->aktif,
        ])->values()->toArray();

        // Lookup map [unit_id (int) => nama_unit (string)]
        $unitNames = $unitsList->pluck('nama_unit', 'id')->mapWithKeys(fn($name, $id) => [(int) $id => (string) $name]);

        // ── 6. Grafik Bulanan (Januari–Desember) — Cached 60 Detik per Tahun ──
        // Jika filter tahun tidak dipilih ("Semua Tahun"), fallback ke tahun berjalan (current year)
        // agar grafik bulanan tidak kosong saat dashboard pertama kali dimuat.
        $chartYear = $year;
        $monthlyCacheKey = "admin_dashboard_monthly_{$chartYear}_{$adminKey}";

        $monthlyChartData = Cache::remember($monthlyCacheKey, 60, function () use ($chartYear, $unitNames, $admin) {
            $monthlyRaw = Ticket::query()->incomingFor($admin)
                ->selectRaw('MONTH(created_at) as bulan, unit_id, COUNT(*) as total')
                ->whereYear('created_at', $chartYear)
                ->groupBy('bulan', 'unit_id')
                ->get();

            // Optimasi O(1) key lookup: [bulan][unit_id] => total
            $monthlyLookup = [];
            foreach ($monthlyRaw as $r) {
                $b = (int) $r->bulan;
                $uId = (int) $r->unit_id;
                $monthlyLookup[$b][$uId] = (int) $r->total;
            }

            return collect(range(1, 12))->map(function ($b) use ($monthlyLookup, $unitNames) {
                $row = ['bulan' => date('M', mktime(0, 0, 0, $b, 1))];
                foreach ($unitNames as $id => $name) {
                    $row[$name] = $monthlyLookup[$b][$id] ?? 0;
                }
                return $row;
            })->toArray();
        });

        // ── 7. Grafik Tahunan — Cached 60 Detik ──
        $yearlyChartData = Cache::remember("admin_dashboard_yearly_{$adminKey}", 60, function () use ($unitNames, $admin) {
            $yearlyRaw = Ticket::query()->incomingFor($admin)
                ->selectRaw('YEAR(created_at) as tahun, unit_id, COUNT(*) as total')
                ->groupBy('tahun', 'unit_id')
                ->get();

            // Optimasi O(1) key lookup: [tahun][unit_id] => total
            $yearlyLookup = [];
            $allYears = [];
            foreach ($yearlyRaw as $r) {
                $t = (string) $r->tahun;
                $uId = (int) $r->unit_id;
                $yearlyLookup[$t][$uId] = (int) $r->total;
                $allYears[$t] = true;
            }
            ksort($allYears);

            $result = [];
            foreach (array_keys($allYears) as $tahun) {
                $row = ['tahun' => (string) $tahun];
                foreach ($unitNames as $id => $name) {
                    $row[$name] = $yearlyLookup[$tahun][$id] ?? 0;
                }
                $result[] = $row;
            }

            return $result;
        });

        // ── 8. Grafik per Sub Unit (Mengikuti filter bulan & tahun) ──
        $subUnitQuery = Ticket::query()->incomingFor($admin)->selectRaw('tickets.unit_id, tickets.sub_unit_id, sub_units.nama_layanan, COUNT(tickets.id) as total')
            ->join('sub_units', 'tickets.sub_unit_id', '=', 'sub_units.id')
            ->whereNotNull('tickets.sub_unit_id');

        if ($year) {
            $subUnitQuery->whereYear('tickets.created_at', $year);
        }
        if ($month) {
            $subUnitQuery->whereMonth('tickets.created_at', $month);
        }

        $subUnitRaw = $subUnitQuery
            ->groupBy('tickets.unit_id', 'tickets.sub_unit_id', 'sub_units.nama_layanan')
            ->get();

        $subUnitChartData = [];
        // Inisialisasi slot untuk seluruh unit aktif agar dropdown aman dari undefined
        foreach ($units as $u) {
            $subUnitChartData[(string) $u['id']] = [];
        }

        foreach ($subUnitRaw->groupBy('unit_id') as $unitId => $items) {
            $subUnitChartData[(string) $unitId] = $items->map(fn($i) => [
                'name' => (string) ($i->nama_layanan ?? 'Unknown'),
                'value' => (int) $i->total,
            ])->values()->toArray();
        }

        // Agregat lintas seluruh unit
        $subUnitChartData['_all'] = $subUnitRaw
            ->groupBy('sub_unit_id')
            ->map(fn($items) => [
                'name' => (string) ($items->first()->nama_layanan ?? 'Unknown'),
                'value' => (int) $items->sum('total'),
            ])->values()->toArray();

        // ── 9. Top 5 User Sepanjang Waktu (Cached 60s) ──
        $topUsersAll = Cache::remember("admin_dashboard_top_users_all_{$adminKey}", 60, function () use ($scope) {
            return $scope(DB::table('tickets'))
                ->join('users', 'tickets.user_id', '=', 'users.id')
                ->select('users.username', DB::raw('COUNT(*) as total_tiket'))
                ->groupBy('users.id', 'users.username')
                ->orderByDesc('total_tiket')
                ->limit(5)
                ->get()
                ->map(fn($u) => [
                    'username' => (string) $u->username,
                    'total_tiket' => (int) $u->total_tiket,
                ])
                ->toArray();
        });

        // ── 10. Tren CSAT 12 Bulan Terakhir (Cached 60s) ──
        $csatTrend = Cache::remember("admin_dashboard_csat_trend_12m_{$adminKey}", 60, function () use ($scope) {
            return $scope(DB::table('csats')->join('tickets', 'csats.ticket_id', '=', 'tickets.id'))
                ->select(
                    DB::raw("DATE_FORMAT(csats.created_at, '%Y-%m') as bulan"),
                    DB::raw('ROUND(AVG(rating), 2) as rata_rata'),
                    DB::raw('COUNT(*) as total')
                )
                ->where('csats.created_at', '>=', now()->subYear())
                ->groupBy(DB::raw("DATE_FORMAT(csats.created_at, '%Y-%m')"))
                ->orderBy('bulan')
                ->get()
                ->map(fn($c) => [
                    'bulan' => (string) $c->bulan,
                    'rata_rata' => (float) $c->rata_rata,
                    'total' => (int) $c->total,
                ])
                ->toArray();
        });

        // ── 11. Tiket Bulanan 12 Bulan Terakhir (Cached 60s) ──
        $tiketBulanan = Cache::remember("admin_dashboard_ticket_monthly_trend_12m_{$adminKey}", 60, function () use ($scope) {
            return $scope(DB::table('tickets'))
                ->select(
                    DB::raw("DATE_FORMAT(created_at, '%Y-%m') as bulan"),
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN status IN ('Selesai', 'Solve', 'selesai', 'solve') THEN 1 ELSE 0 END) as selesai"),
                    DB::raw("SUM(CASE WHEN status NOT IN ('Selesai', 'Solve', 'selesai', 'solve') THEN 1 ELSE 0 END) as aktif")
                )
                ->where('created_at', '>=', now()->subYear())
                ->groupBy(DB::raw("DATE_FORMAT(created_at, '%Y-%m')"))
                ->orderBy('bulan')
                ->get()
                ->map(fn($t) => [
                    'bulan' => (string) $t->bulan,
                    'total' => (int) $t->total,
                    'selesai' => (int) $t->selesai,
                    'aktif' => (int) $t->aktif,
                ])
                ->toArray();
        });

        // ── 12. Data Kepatuhan SLA & Status SLA Aktif ──
        $slaNow = now();
        $slaClock = DB::query()->selectRaw('? as checked_at', [$slaNow->toDateTimeString()]);
        $slaRunningSql = "ticket_sla_tracking.paused_at IS NULL AND tickets.status <> 'pending'";
        $responseOverdueSql = "(ticket_sla_tracking.responded_at IS NULL AND {$slaRunningSql}
            AND ticket_sla_tracking.sla_response_deadline IS NOT NULL
            AND ticket_sla_tracking.sla_response_deadline < sla_clock.checked_at)";
        $resolutionOverdueSql = "(ticket_sla_tracking.resolved_at IS NULL AND {$slaRunningSql}
            AND ticket_sla_tracking.sla_resolution_deadline IS NOT NULL
            AND ticket_sla_tracking.sla_resolution_deadline < sla_clock.checked_at)";

        // A. Status SLA Aktif (Real-time untuk tiket yang saat ini aktif: open, on_proses, pending)
        $activeBreachQuery = $scope(DB::table('ticket_sla_tracking')
            ->join('tickets', 'ticket_sla_tracking.ticket_id', '=', 'tickets.id'))
            ->crossJoinSub($slaClock, 'sla_clock')
            ->whereIn('tickets.status', ['open', 'on_proses', 'pending'])
            ->selectRaw("
                SUM(CASE WHEN 
                    ticket_sla_tracking.is_response_breached = 1 
                    OR (ticket_sla_tracking.responded_at IS NOT NULL AND ticket_sla_tracking.sla_response_deadline IS NOT NULL AND ticket_sla_tracking.responded_at > ticket_sla_tracking.sla_response_deadline)
                    OR {$responseOverdueSql}
                    OR ticket_sla_tracking.is_resolution_breached = 1 
                    OR (ticket_sla_tracking.resolved_at IS NOT NULL AND ticket_sla_tracking.sla_resolution_deadline IS NOT NULL AND ticket_sla_tracking.resolved_at > ticket_sla_tracking.sla_resolution_deadline)
                    OR {$resolutionOverdueSql}
                THEN 1 ELSE 0 END) as active_breach,
                SUM(CASE WHEN 
                    ticket_sla_tracking.resolved_at IS NULL 
                    AND ticket_sla_tracking.is_resolution_breached = 0
                    AND {$slaRunningSql}
                    AND (ticket_sla_tracking.sla_resolution_starts_at IS NULL OR ticket_sla_tracking.sla_resolution_starts_at <= sla_clock.checked_at)
                    AND ticket_sla_tracking.sla_resolution_deadline >= sla_clock.checked_at
                    AND ticket_sla_tracking.sla_resolution_deadline <= ?
                THEN 1 ELSE 0 END) as active_warning
            ", [$slaNow->copy()->addDay()])->first();

        $activeSlaBreach = (int) ($activeBreachQuery->active_breach ?? 0);
        $activeSlaWarning = (int) ($activeBreachQuery->active_warning ?? 0);

        // B. Metrik Kepatuhan SLA & Distribusi (Mengikuti filter Bulan & Tahun Dashboard)
        $slaUnitIdInput = $request->input('sla_unit_id');
        $slaUnitId = ($slaUnitIdInput !== null && $slaUnitIdInput !== '') ? (int) $slaUnitIdInput : null;

        $slaQuery = TicketSlaTracking::query()
            ->join('tickets', 'ticket_sla_tracking.ticket_id', '=', 'tickets.id')
            ->join('sub_units', 'tickets.sub_unit_id', '=', 'sub_units.id')
            ->join('units', 'sub_units.unit_id', '=', 'units.id')
            ->crossJoinSub($slaClock, 'sla_clock')
            ->whereNotIn('tickets.status', ['reject', 'dibatalkan']);
        $scope($slaQuery);

        if ($year) {
            $slaQuery->whereYear('tickets.created_at', $year);
        }
        if ($month) {
            $slaQuery->whereMonth('tickets.created_at', $month);
        }
        if ($slaUnitId) {
            $slaQuery->where('units.id', $slaUnitId);
        }

        // Ekspresi SQL Real-Time Evaluasi SLA Breach & On-Time
        $respBreachSql = "(ticket_sla_tracking.is_response_breached = 1
            OR (ticket_sla_tracking.responded_at IS NOT NULL AND ticket_sla_tracking.sla_response_deadline IS NOT NULL AND ticket_sla_tracking.responded_at > ticket_sla_tracking.sla_response_deadline)
            OR {$responseOverdueSql})";

        $respEvalSql = "(ticket_sla_tracking.responded_at IS NOT NULL
            OR ticket_sla_tracking.is_response_breached = 1
            OR {$responseOverdueSql})";

        $respOnTimeSql = '(ticket_sla_tracking.responded_at IS NOT NULL 
            AND (ticket_sla_tracking.sla_response_deadline IS NULL OR ticket_sla_tracking.responded_at <= ticket_sla_tracking.sla_response_deadline) 
            AND ticket_sla_tracking.is_response_breached = 0)';

        $resBreachSql = "(ticket_sla_tracking.is_resolution_breached = 1
            OR (ticket_sla_tracking.resolved_at IS NOT NULL AND ticket_sla_tracking.sla_resolution_deadline IS NOT NULL AND ticket_sla_tracking.resolved_at > ticket_sla_tracking.sla_resolution_deadline)
            OR {$resolutionOverdueSql})";

        $resEvalSql = "(ticket_sla_tracking.resolved_at IS NOT NULL
            OR ticket_sla_tracking.is_resolution_breached = 1
            OR {$resolutionOverdueSql})";

        $resOnTimeSql = '(ticket_sla_tracking.resolved_at IS NOT NULL 
            AND (ticket_sla_tracking.sla_resolution_deadline IS NULL OR ticket_sla_tracking.resolved_at <= ticket_sla_tracking.sla_resolution_deadline) 
            AND ticket_sla_tracking.is_resolution_breached = 0)';

        $slaAggregates = (clone $slaQuery)->selectRaw("
            COUNT(*) as total_all,
            SUM(CASE WHEN {$respOnTimeSql} THEN 1 ELSE 0 END) as responded_on_time,
            SUM(CASE WHEN {$respEvalSql} THEN 1 ELSE 0 END) as response_evaluated,
            SUM(CASE WHEN {$resOnTimeSql} THEN 1 ELSE 0 END) as resolved_on_time,
            SUM(CASE WHEN {$resEvalSql} THEN 1 ELSE 0 END) as resolution_evaluated,
            SUM(CASE WHEN {$respBreachSql} THEN 1 ELSE 0 END) as response_breach,
            SUM(CASE WHEN {$resBreachSql} THEN 1 ELSE 0 END) as resolution_breach,
            SUM(CASE WHEN ({$respBreachSql}) OR ({$resBreachSql}) THEN 1 ELSE 0 END) as total_unique_breach,
            SUM(CASE WHEN NOT ({$respBreachSql}) AND NOT ({$resBreachSql}) THEN 1 ELSE 0 END) as within_sla,
            SUM(CASE WHEN ({$respBreachSql}) AND NOT ({$resBreachSql}) THEN 1 ELSE 0 END) as response_breach_only,
            SUM(CASE WHEN NOT ({$respBreachSql}) AND ({$resBreachSql}) THEN 1 ELSE 0 END) as resolution_breach_only,
            SUM(CASE WHEN ({$respBreachSql}) AND ({$resBreachSql}) THEN 1 ELSE 0 END) as both_breach
        ")->first();

        $totalAll = (int) ($slaAggregates->total_all ?? 0);
        $respondedOnTime = (int) ($slaAggregates->responded_on_time ?? 0);
        $responseEvaluated = (int) ($slaAggregates->response_evaluated ?? 0);
        $resolvedOnTime = (int) ($slaAggregates->resolved_on_time ?? 0);
        $resolutionEvaluated = (int) ($slaAggregates->resolution_evaluated ?? 0);
        $totalBreach = (int) ($slaAggregates->total_unique_breach ?? 0);

        // Kepatuhan SLA dihitung berdasarkan tiket yang telah dievaluasi statusnya:
        // (tiket tepat waktu / total tiket dievaluasi) * 100.
        // Tiket yang belum mencapai deadline respon/resolusi tidak menurunkan skor sebelum jatuh tempo.
        $responseCompliance = $responseEvaluated > 0
            ? (float) min(100.0, max(0.0, round(($respondedOnTime / $responseEvaluated) * 100, 1)))
            : 100.0;

        $resolutionCompliance = $resolutionEvaluated > 0
            ? (float) min(100.0, max(0.0, round(($resolvedOnTime / $resolutionEvaluated) * 100, 1)))
            : 100.0;

        // Distribusi Kepatuhan SLA (Mutually Exclusive — total elemen sama persis dengan $totalAll)
        $slaPieChartData = [
            ['name' => 'Dalam SLA', 'value' => (int) ($slaAggregates->within_sla ?? 0)],
            ['name' => 'Pelanggaran Respon', 'value' => (int) ($slaAggregates->response_breach_only ?? 0)],
            ['name' => 'Pelanggaran Penyelesaian', 'value' => (int) ($slaAggregates->resolution_breach_only ?? 0)],
            ['name' => 'Pelanggaran Keduanya', 'value' => (int) ($slaAggregates->both_breach ?? 0)],
        ];

        // Kepatuhan SLA per Unit (Mengikuti filter Bulan/Tahun & Unit terpilih) — Cached 60s
        $slaBarCacheKey = 'admin_dashboard_sla_bar_' . md5(($year ?? 'all') . '_' . ($month ?? 'all') . '_' . ($slaUnitId ?? 'all') . "_{$adminKey}");
        $slaBarChartData = Cache::remember($slaBarCacheKey, 60, function () use ($year, $month, $slaUnitId, $respBreachSql, $resBreachSql, $slaClock, $scope) {
            $query = $scope(DB::table('ticket_sla_tracking')
                ->join('tickets', 'ticket_sla_tracking.ticket_id', '=', 'tickets.id'))
                ->crossJoinSub($slaClock, 'sla_clock')
                ->join('sub_units', 'tickets.sub_unit_id', '=', 'sub_units.id')
                ->join('units', 'sub_units.unit_id', '=', 'units.id')
                ->whereNotIn('tickets.status', ['reject', 'dibatalkan'])
                ->select(
                    'units.nama_unit as unit_nama',
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN NOT ({$respBreachSql}) AND NOT ({$resBreachSql}) THEN 1 ELSE 0 END) as dalam_sla"),
                    DB::raw("SUM(CASE WHEN ({$respBreachSql}) OR ({$resBreachSql}) THEN 1 ELSE 0 END) as breach")
                );

            if ($year) {
                $query->whereYear('tickets.created_at', $year);
            }
            if ($month) {
                $query->whereMonth('tickets.created_at', $month);
            }
            if ($slaUnitId) {
                $query->where('units.id', $slaUnitId);
            }

            return $query->groupBy('units.id', 'units.nama_unit')
                ->get()
                ->map(fn($row) => [
                    'unit_nama' => (string) $row->unit_nama,
                    'total' => (int) $row->total,
                    'dalam_sla' => (int) $row->dalam_sla,
                    'breach' => (int) $row->breach,
                ])
                ->toArray();
        });

        // Tren Kepatuhan SLA Bulanan (Januari–Desember) — Mengikuti Tahun Terpilih (Cached 60s)
        $slaTrendYear = $year;
        $slaTrendCacheKey = "admin_dashboard_sla_trend_{$slaTrendYear}_{$adminKey}";
        $slaTrendData = Cache::remember($slaTrendCacheKey, 60, function () use ($slaTrendYear, $respBreachSql, $resBreachSql, $slaClock, $scope) {
            $trendRaw = $scope(DB::table('ticket_sla_tracking')
                ->join('tickets', 'ticket_sla_tracking.ticket_id', '=', 'tickets.id'))
                ->crossJoinSub($slaClock, 'sla_clock')
                ->whereYear('tickets.created_at', $slaTrendYear)
                ->whereNotIn('tickets.status', ['reject', 'dibatalkan'])
                ->select(
                    DB::raw('MONTH(tickets.created_at) as bulan_num'),
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN NOT ({$respBreachSql}) AND NOT ({$resBreachSql}) THEN 1 ELSE 0 END) as dalam_sla")
                )
                ->groupBy(DB::raw('MONTH(tickets.created_at)'))
                ->get()
                ->keyBy('bulan_num');

            return collect(range(1, 12))->map(function ($b) use ($trendRaw) {
                $row = $trendRaw->get($b);
                $total = (int) ($row->total ?? 0);
                $dalamSla = (int) ($row->dalam_sla ?? 0);
                $persentase = $total > 0 ? (float) round(($dalamSla / $total) * 100, 1) : 100.0;

                return [
                    'bulan' => date('M', mktime(0, 0, 0, $b, 1)),
                    'total' => $total,
                    'dalam_sla' => $dalamSla,
                    'persentase_sla' => $persentase,
                ];
            })->toArray();
        });

        // ── 13. Grafik Tiket Harian (7 Hari Terakhir) ──
        $startDate = now()->subDays(6)->startOfDay();
        $dailyRaw = Ticket::query()->incomingFor($admin)->selectRaw('DATE(created_at) as date, unit_id, COUNT(*) as total')
            ->where('created_at', '>=', $startDate)
            ->groupBy('date', 'unit_id')
            ->get();

        // Optimasi O(1) key lookup: [date][unit_id] => total
        $dailyLookup = [];
        foreach ($dailyRaw as $r) {
            $dailyLookup[$r->date][(int) $r->unit_id] = (int) $r->total;
        }

        $dailyChartData = [];
        for ($i = 6; $i >= 0; $i--) {
            $dateStr = now()->subDays($i)->format('Y-m-d');
            $row = ['date' => $dateStr];
            foreach ($unitNames as $id => $name) {
                $row[$name] = $dailyLookup[$dateStr][$id] ?? 0;
            }
            $dailyChartData[] = $row;
        }

        // ── 14. Serialisasi Props & Render ke Inertia ──
        return Inertia::render('Admin/Dashboard/Index', [
            'totalTickets' => $totalTickets,
            'statusCounts' => $statusCounts,
            'topUsers' => $topUsers,
            'topUsersAll' => $topUsersAll,
            'csatTrend' => $csatTrend,
            'tiketBulanan' => $tiketBulanan,
            'followUpTickets' => $followUpTickets,
            'assignedToMeTickets' => $assignedToMeTickets,
            'monthlyChartData' => $monthlyChartData,
            'yearlyChartData' => $yearlyChartData,
            'dailyChartData' => $dailyChartData,
            'subUnitChartData' => $subUnitChartData,
            'units' => $units,
            'filters' => [
                'month' => $month,
                'year' => $year,
            ],
            'slaStats' => [
                'responseCompliance' => $responseCompliance,
                'resolutionCompliance' => $resolutionCompliance,
                'totalBreach' => $totalBreach,
                'totalWarning' => $activeSlaWarning,
                'totalAll' => $totalAll,
                'activeBreach' => $activeSlaBreach,
                'activeWarning' => $activeSlaWarning,
            ],
            'slaPieChartData' => $slaPieChartData,
            'slaBarChartData' => $slaBarChartData,
            'slaTrendData' => $slaTrendData,
            'slaTrendYear' => $slaTrendYear,
            'slaFilters' => [
                'period' => $month ? sprintf('%04d-%02d', $year, $month) : (string) $year,
                'unitId' => $slaUnitId,
                'year' => $year,
                'month' => $month,
            ],
        ]);
    }

    private function resolveYear(Request $request): int
    {
        $currentYear = (int) now()->year;
        $year = (int) $request->input('year');

        return ($year >= 2000 && $year <= $currentYear + 1) ? $year : $currentYear;
    }
}
