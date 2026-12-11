<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LaporanKinerjaOperatorExport;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ExternalPublication;
use App\Models\SubUnit;
use App\Models\SystemConfig;
use App\Models\Unit;
use App\Services\OperatorPerformanceReportService;
use App\Services\PdfChartSvgBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class LaporanOperatorController extends Controller
{
    public function __construct(
        private OperatorPerformanceReportService $reportService,
        private PdfChartSvgBuilder $chartSvgBuilder,
    ) {}

    public function index(Request $request)
    {
        $report = $this->reportService->buildReport(
            $request->only(['year', 'month', 'date_from', 'date_to', 'unit_id', 'sub_unit_id', 'search'])
        );

        $filters = $report['filters'];
        $unitId = $filters['unit_id'];

        $units = Unit::aktif()->orderBy('nama_unit')->get(['id', 'nama_unit']);
        $subUnits = $unitId
            ? SubUnit::where('unit_id', $unitId)->orderBy('nama_layanan')->get(['id', 'unit_id', 'nama_layanan'])
            : [];

        $summary = $report['summary'];

        return Inertia::render('Admin/Laporan/KinerjaOperator', [
            'filters' => [
                'year' => $filters['year'],
                'month' => $filters['month'],
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
                'unit_id' => $filters['unit_id'],
                'sub_unit_id' => $filters['sub_unit_id'],
                'search' => $filters['search'],
            ],
            'units' => $units,
            'subUnits' => $subUnits,
            'operators' => $report['operators'],
            'summary' => [
                'totalOperators' => $summary['totalOperators'],
                'activeOperators' => $summary['activeOperators'],
                'totalAssigned' => $summary['totalAssigned'],
                'totalActive' => $summary['totalActive'],
                'totalSolved' => $summary['totalSolved'],
                'totalRejected' => $summary['totalRejected'],
                'totalReviews' => $summary['totalReviews'],
                'totalExternalPublications' => $summary['totalExternalPublications'],
                'totalExternalBerita' => $summary['totalExternalBerita'],
                'totalExternalArtikel' => $summary['totalExternalArtikel'],
                'avgActivePerOperator' => $summary['avgActivePerOperator'],
                'overallAvgRating' => $summary['overallAvgRating'],
                'avgCompliance' => $summary['avgCompliance'],
            ],
            'externalPublications' => $report['externalPublications'],
            'platformOptions' => ExternalPublication::platformOptions(),
            'workloadChartData' => $report['workloadChartData'],
            'performanceChartData' => $report['performanceChartData'],
        ]);
    }

    public function show(Admin $admin, Request $request)
    {
        $detail = $this->reportService->buildOperatorDetail(
            $admin,
            $request->only(['year', 'month', 'date_from', 'date_to', 'unit_id', 'sub_unit_id'])
        );

        $filters = $detail['filters'];
        $unitId = $filters['unit_id'];

        $units = Unit::aktif()->orderBy('nama_unit')->get(['id', 'nama_unit']);
        $subUnits = $unitId
            ? SubUnit::where('unit_id', $unitId)->orderBy('nama_layanan')->get(['id', 'unit_id', 'nama_layanan'])
            : [];

        return Inertia::render('Admin/Laporan/KinerjaOperatorDetail', [
            'detail' => $detail,
            'units' => $units,
            'subUnits' => $subUnits,
            'platformOptions' => ExternalPublication::platformOptions(),
            'periodeLabel' => $this->reportService->buildPeriodeLabel($filters) ?? 'Semua Periode',
            'filterLabel' => $this->reportService->buildFilterLabel($filters, 'Unit'),
        ]);
    }

    public function exportDetailPdf(Admin $admin, Request $request)
    {
        ini_set('memory_limit', '256M');
        ini_set('max_execution_time', 300);

        $detail = $this->reportService->buildOperatorDetail(
            $admin,
            $request->only(['year', 'month', 'date_from', 'date_to', 'unit_id', 'sub_unit_id'])
        );

        $filters = $detail['filters'];
        $periodePrint = $this->reportService->buildPeriodeLabel($filters);
        $filterPrint = $this->reportService->buildFilterLabel($filters, 'Unit');
        $viewer = auth('admin')->user();

        $systemName = (string) (SystemConfig::getValue('nama_sistem', 'HaloAPU') ?: 'HaloAPU');
        $charts = [
            'trendSvg' => $this->chartSvgBuilder->buildActivityTrendSvg($detail['trend']),
            'servicesSvg' => $this->chartSvgBuilder->buildTopServicesSvg($detail['breakdowns']['by_service']),
            'benchmarkSvg' => $this->chartSvgBuilder->buildBenchmarkComparisonSvg($detail),
        ];

        $pdf = Pdf::loadView('exports.laporan-kinerja-individu-detail-pdf', [
            'detail' => $detail,
            'charts' => $charts,
            'periodePrint' => $periodePrint,
            'filterPrint' => $filterPrint,
            'logo' => $this->resolveLogoDataUri(),
            'adminAvatar' => $this->resolveAdminAvatarDataUri($admin),
            'systemName' => $systemName,
            'userName' => $viewer->name ?? $viewer->username ?? 'Admin',
        ])->setPaper('a4', 'portrait')->setOption([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
            'dpi' => 120,
        ]);

        $slug = Str::slug($admin->username ?: $admin->name ?: 'individu');
        $filename = "rapor-kinerja-individu-{$slug}-" . date('Ymd-His') . '.pdf';

        return $pdf->download($filename);
    }

    public function ulasan(Admin $admin, Request $request)
    {
        $reviews = $this->reportService->reviewsForAdmin(
            $admin,
            $request->only(['year', 'month', 'date_from', 'date_to', 'unit_id', 'sub_unit_id'])
        );

        return response()->json([
            'admin' => [
                'id' => $admin->id,
                'name' => $admin->name,
                'username' => $admin->username,
            ],
            'reviews' => $reviews,
        ]);
    }

    public function export(Request $request)
    {
        $filters = $request->only(['year', 'month', 'date_from', 'date_to', 'unit_id', 'sub_unit_id', 'search']);
        $admin = auth('admin')->user();
        $filename = 'laporan-kinerja-individu-' . date('Ymd-His') . '.xlsx';

        return Excel::download(
            new LaporanKinerjaOperatorExport($filters, $admin, $this->reportService),
            $filename
        );
    }

    public function exportPdf(Request $request)
    {
        ini_set('memory_limit', '256M');
        ini_set('max_execution_time', 300);

        $report = $this->reportService->buildReport(
            $request->only(['year', 'month', 'date_from', 'date_to', 'unit_id', 'sub_unit_id', 'search'])
        );
        $filters = $report['filters'];
        $summary = $report['summary'];
        $admin = auth('admin')->user();

        $operatorData = $report['operators']->map(fn (array $op) => [
            'name' => $op['name'],
            'username' => $op['username'],
            'units' => implode(', ', $op['units']),
            'active_tickets' => $op['active_tickets'],
            'solved_tickets' => $op['solved_tickets'],
            'rejected_tickets' => $op['rejected_tickets'],
            'total_tickets' => $op['total_tickets'],
            'resolution_compliance' => $op['resolution_compliance'],
            'resolution_breaches' => $op['resolution_breaches'],
            'avg_rating' => $op['avg_rating'],
            'total_reviews' => $op['total_reviews'],
            'external_publications' => $op['external_publications'],
            'external_berita' => $op['external_berita'],
            'external_artikel' => $op['external_artikel'],
            'workload_avg_score' => $op['workload_avg_score'] ?? null,
            'performance_status' => $op['performance_status'] ?? null,
        ])->values();

        $periodePrint = $this->reportService->buildPeriodeLabel($filters);
        $filterPrint = $this->reportService->buildFilterLabel($filters, 'Unit');
        $systemName = (string) (SystemConfig::getValue('nama_sistem', 'HaloAPU') ?: 'HaloAPU');

        $pdf = Pdf::loadView('exports.laporan-kinerja-operator-pdf', [
            'operators' => $operatorData,
            'summary' => [
                'totalOperators' => $summary['totalOperators'],
                'totalTickets' => $summary['totalAssigned'],
                'totalSolved' => $summary['totalSolved'],
                'totalActive' => $summary['totalActive'],
                'avgCompliance' => $summary['avgCompliance'],
                'avgRating' => $summary['overallAvgRating'],
                'externalPublications' => $summary['totalExternalPublications'],
            ],
            'totals' => [
                'active' => $summary['totalActive'],
                'solved' => $summary['totalSolved'],
                'rejected' => $summary['totalRejected'],
                'total' => $summary['totalAssigned'],
                'avgCompliance' => $summary['avgCompliance'],
                'breaches' => $summary['totalResolutionBreaches'],
                'avgRating' => $summary['overallAvgRating'],
                'reviews' => $summary['totalReviews'],
                'externalPublications' => $summary['totalExternalPublications'],
            ],
            'periodePrint' => $periodePrint,
            'filterPrint' => $filterPrint,
            'logo' => $this->resolveLogoDataUri(),
            'systemName' => $systemName,
            'userName' => $admin->name ?? $admin->username,
        ])->setPaper('a4', 'landscape')->setOption([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
            'dpi' => 120,
        ]);

        $filename = 'laporan-kinerja-individu-' . date('Ymd-His') . '.pdf';

        return $pdf->download($filename);
    }

    private function resolveAdminAvatarDataUri(Admin $admin): ?string
    {
        $raw = trim((string) ($admin->avatar_path ?: ($admin->avatar ?? '')));
        if ($raw === '') {
            return null;
        }

        $clean = (string) preg_replace('#^/?storage/#i', '', ltrim($raw, '/'));
        $candidates = [
            storage_path('app/public/' . $clean),
            public_path('storage/' . $clean),
            public_path(ltrim($raw, '/')),
        ];

        foreach ($candidates as $path) {
            try {
                if (! File::exists($path) || is_dir($path)) {
                    continue;
                }

                $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'png' => 'image/png',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'webp' => 'image/webp',
                    default => 'image/png',
                };

                $bytes = file_get_contents($path);
                if ($bytes === false || $bytes === '') {
                    continue;
                }

                return "data:{$mime};base64," . base64_encode($bytes);
            } catch (\Throwable) {
            }
        }

        return null;
    }

    /**
     * Resolve the configured system logo or public fallback into a base64 data URI safe for offline DomPDF rendering.
     */
    private function resolveLogoDataUri(): ?string
    {
        $candidates = [];
        try {
            $configured = trim((string) (SystemConfig::getValue('logo_path') ?? ''));
            if ($configured !== '') {
                $clean = ltrim($configured, '/');
                $candidates[] = storage_path('app/public/' . $clean);
                $candidates[] = public_path('storage/' . $clean);
                $candidates[] = public_path($clean);
            }
        } catch (\Throwable) {
        }

        $candidates[] = public_path('storage/logo.png');
        $candidates[] = public_path('images/logo.png');

        $brandingDir = storage_path('app/public/branding');
        if (File::isDirectory($brandingDir)) {
            $brandingFiles = File::files($brandingDir);
            usort($brandingFiles, static fn ($a, $b): int => $b->getMTime() <=> $a->getMTime());
            foreach ($brandingFiles as $file) {
                $candidates[] = $file->getPathname();
            }
        }

        foreach ($candidates as $path) {
            try {
                if (! File::exists($path) || is_dir($path)) {
                    continue;
                }

                $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'png' => 'image/png',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'webp' => 'image/webp',
                    'svg' => 'image/svg+xml',
                    default => 'image/png',
                };

                $bytes = file_get_contents($path);
                if ($bytes === false || $bytes === '') {
                    continue;
                }

                return "data:{$mime};base64," . base64_encode($bytes);
            } catch (\Throwable) {
            }
        }

        return null;
    }
}
