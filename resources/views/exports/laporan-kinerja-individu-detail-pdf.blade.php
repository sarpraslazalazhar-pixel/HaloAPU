<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rapor Kinerja Individu - {{ $detail['admin']['name'] }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        @page {
            size: A4 portrait;
            margin: 12mm 12mm 16mm 12mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.5pt;
            line-height: 1.4;
            color: #1E293B;
            background: #FFFFFF;
        }

        .running-footer {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            height: 9mm;
            border-top: 1px solid #CBD5E1;
            padding-top: 3px;
            font-size: 7pt;
            color: #64748B;
        }

        .running-footer table {
            width: 100%;
            border-collapse: collapse;
        }

        .page-num:after {
            content: counter(page);
        }

        .masthead {
            width: 100%;
            border-collapse: collapse;
            background: #0F294A;
            color: #FFFFFF;
            border-bottom: 4px solid #0284C7;
            margin-bottom: 10px;
        }

        .masthead td {
            padding: 10px 12px;
            vertical-align: middle;
        }

        .logo-wrap {
            background: #FFFFFF;
            border-radius: 6px;
            padding: 4px;
            display: inline-block;
            text-align: center;
        }

        .logo-img {
            max-width: 46px;
            max-height: 46px;
            display: block;
        }

        .eyebrow {
            font-size: 7pt;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #7DD3FC;
            font-weight: bold;
            margin-bottom: 2px;
        }

        .doc-title {
            font-size: 14pt;
            font-weight: bold;
            color: #FFFFFF;
            letter-spacing: 0.2px;
            margin-bottom: 3px;
        }

        .doc-sub {
            font-size: 8pt;
            color: #E2E8F0;
        }

        .meta-right {
            text-align: right;
            font-size: 7.2pt;
            color: #CBD5E1;
            line-height: 1.5;
        }

        .layout-two-col {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px 10px -8px;
        }

        .layout-two-col > tbody > tr > td {
            vertical-align: top;
        }

        .card {
            border: 1px solid #E2E8F0;
            border-radius: 5px;
            background: #FFFFFF;
            padding: 10px 12px;
        }

        .card-soft {
            border: 1px solid #CBD5E1;
            border-radius: 5px;
            background: #F8FAFC;
            padding: 10px 12px;
        }

        .avatar-circle {
            width: 36px;
            height: 36px;
            border-radius: 18px;
            background: #0284C7;
            color: #FFFFFF;
            font-weight: bold;
            font-size: 11pt;
            text-align: center;
            line-height: 36px;
        }

        .profile-name {
            font-size: 11.5pt;
            font-weight: bold;
            color: #0F172A;
        }

        .profile-handle {
            font-size: 8pt;
            color: #64748B;
            margin-bottom: 4px;
        }

        .pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 3px;
            font-size: 6.8pt;
            font-weight: bold;
            margin-right: 3px;
            margin-bottom: 2px;
        }

        .pill-slate  { background: #E2E8F0; color: #334155; }
        .pill-sky    { background: #E0F2FE; color: #0369A1; }
        .pill-emerald{ background: #DCFCE7; color: #166534; }
        .pill-amber  { background: #FEF3C7; color: #92400E; }
        .pill-rose   { background: #FFE4E6; color: #BE123C; }
        .pill-violet { background: #EDE9FE; color: #6D28D9; }
        .pill-cyan   { background: #CFFAFE; color: #0E7490; }

        .status-card {
            border: 1px solid #BAE6FD;
            border-left: 4px solid #0284C7;
            border-radius: 5px;
            background: #F0F9FF;
            padding: 10px 12px;
        }

        .status-card.rose {
            border-color: #FECDD3;
            border-left: 4px solid #E11D48;
            background: #FFF1F2;
        }

        .status-card.amber {
            border-color: #FDE68A;
            border-left: 4px solid #D97706;
            background: #FFFBEB;
        }

        .status-card.emerald {
            border-color: #A7F3D0;
            border-left: 4px solid #059669;
            background: #ECFDF5;
        }

        .status-card.slate {
            border-color: #CBD5E1;
            border-left: 4px solid #64748B;
            background: #F8FAFC;
        }

        .status-title {
            font-size: 9pt;
            font-weight: bold;
            color: #0F172A;
            margin-bottom: 3px;
        }

        .status-list {
            margin-left: 13px;
            margin-top: 4px;
            font-size: 7.3pt;
            color: #334155;
        }

        .status-list li {
            margin-bottom: 2px;
        }

        .kpi-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin: 0 -6px 8px -6px;
        }

        .kpi-card {
            width: 33.33%;
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            border-top: 3px solid #0F294A;
            border-radius: 4px;
            padding: 6px 9px;
            vertical-align: top;
        }

        .kpi-amber   { border-top-color: #D97706; }
        .kpi-emerald { border-top-color: #059669; }
        .kpi-blue    { border-top-color: #2563EB; }
        .kpi-violet  { border-top-color: #7C3AED; }
        .kpi-rose    { border-top-color: #E11D48; }
        .kpi-cyan    { border-top-color: #0891B2; }

        .kpi-label {
            font-size: 6.8pt;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748B;
            font-weight: bold;
        }

        .kpi-value {
            font-size: 14.5pt;
            font-weight: bold;
            color: #0F172A;
            margin: 2px 0;
        }

        .kpi-sub {
            font-size: 7pt;
            color: #475569;
        }

        .section-bar {
            background: #F1F5F9;
            border-left: 4px solid #0F294A;
            padding: 5px 9px;
            font-size: 9pt;
            font-weight: bold;
            color: #0F294A;
            margin: 10px 0 6px 0;
        }

        .chart-card {
            border: 1px solid #CBD5E1;
            border-radius: 5px;
            background: #FFFFFF;
            padding: 8px 10px;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }

        .chart-title {
            font-size: 8.5pt;
            font-weight: bold;
            color: #0F294A;
            margin-bottom: 2px;
        }

        .chart-subtitle {
            font-size: 7pt;
            color: #64748B;
            margin-bottom: 5px;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .data-table thead {
            display: table-header-group;
        }

        .data-table th {
            background: #0F294A;
            color: #FFFFFF;
            font-size: 7pt;
            font-weight: bold;
            border: 1px solid #0F294A;
            padding: 5px 6px;
            text-align: left;
        }

        .data-table td {
            border: 1px solid #CBD5E1;
            padding: 4.5px 6px;
            font-size: 7.2pt;
            vertical-align: top;
        }

        .data-table tbody tr {
            page-break-inside: avoid;
        }

        .data-table tbody tr:nth-child(even) td {
            background: #F8FAFC;
        }

        .progress-track {
            width: 100%;
            height: 6px;
            background: #E2E8F0;
            border-radius: 3px;
            overflow: hidden;
        }

        .progress-fill-amber {
            height: 6px;
            background: #F59E0B;
            border-radius: 3px;
        }

        .progress-fill-sky {
            height: 6px;
            background: #0284C7;
            border-radius: 3px;
        }

        .progress-fill-rose {
            height: 6px;
            background: #E11D48;
            border-radius: 3px;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            page-break-inside: avoid;
        }

        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 24px;
            font-size: 8pt;
            color: #334155;
        }

        .signature-space {
            height: 42px;
        }

        .signature-line {
            display: inline-block;
            min-width: 150px;
            border-top: 1px solid #475569;
            padding: 4px 14px 0 14px;
            font-weight: bold;
            color: #0F172A;
        }

        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        .font-bold { font-weight: bold; }
        .muted { color: #64748B; }
        .avoid-break { page-break-inside: avoid; }
    </style>
</head>
<body>
@php
    $admin = $detail['admin'];
    $eval = $detail['evaluation'];
    $ticketsSummary = $detail['ticketsSummary'];
    $sla = $detail['sla'];
    $csat = $detail['csat'];
    $workload = $detail['workload'];
    $external = $detail['external'];
    $benchmark = $detail['teamBenchmark'];
    $queue = $detail['queue'];

    $systemTitle = $systemName ?? 'HaloAPU';
    $chartsData = $charts ?? [];
    $trendSvg = $chartsData['trendSvg'] ?? null;
    $servicesSvg = $chartsData['servicesSvg'] ?? null;
    $benchmarkSvg = $chartsData['benchmarkSvg'] ?? null;

    $rawName = trim((string) ($admin['name'] ?? ''));
    $nameParts = array_values(array_filter(explode(' ', $rawName !== '' ? $rawName : $admin['username'])));
    $initials = '';
    foreach (array_slice($nameParts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
    }
    if ($initials === '') {
        $initials = 'OP';
    }

    $tonePillClass = match ($eval['tone'] ?? 'sky') {
        'rose' => 'pill-rose',
        'amber' => 'pill-amber',
        'emerald' => 'pill-emerald',
        'sky' => 'pill-sky',
        default => 'pill-slate',
    };

    $formatMinutes = static function (?int $minutes): string {
        if ($minutes === null) {
            return '-';
        }
        if ($minutes < 60) {
            return $minutes . ' mnt';
        }
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return $hours . ' jam' . ($mins > 0 ? ' ' . $mins . ' mnt' : '');
    };
@endphp

<!-- Running Fixed Footer on Every Page -->
<div class="running-footer">
    <table>
        <tr>
            <td style="text-align: left;">{{ $systemTitle }} — Rapor Kinerja Individu &bull; {{ $admin['name'] }}</td>
            <td style="text-align: right;">Dicetak {{ now()->format('d/m/Y H:i') }} WIB &bull; Halaman <span class="page-num"></span></td>
        </tr>
    </table>
</div>

<!-- Executive Masthead Banner -->
<table class="masthead">
    <tr>
        @if(!empty($logo))
            <td style="width: 11%;">
                <div class="logo-wrap">
                    <img src="{{ $logo }}" alt="Logo" class="logo-img">
                </div>
            </td>
        @endif
        <td style="width: {{ !empty($logo) ? '61%' : '72%' }};">
            <div class="eyebrow">{{ $systemTitle }} &bull; Evaluasi Kinerja Individu</div>
            <div class="doc-title">RAPOR DETAIL KINERJA INDIVIDU</div>
            <div class="doc-sub">
                Periode: <strong>{{ $periodePrint ?? 'Semua Periode' }}</strong>
                @if(!empty($filterPrint))
                    &nbsp;|&nbsp; {{ $filterPrint }}
                @endif
            </div>
        </td>
        <td style="width: 28%;" class="meta-right">
            Dicetak: {{ now()->format('d M Y, H:i') }} WIB<br>
            Oleh: {{ $userName }}<br>
            Tim Aktif: {{ $benchmark['active_operators'] }} / {{ $benchmark['total_operators'] }} individu
        </td>
    </tr>
</table>

<!-- Profile Card + Status Diagnosis Card -->
<table class="layout-two-col avoid-break">
    <tr>
        <td style="width: 52%;">
            <div class="card-soft">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 44px; vertical-align: top;">
                            @if(!empty($adminAvatar))
                                <img src="{{ $adminAvatar }}" alt="Foto Profil" style="width: 36px; height: 36px; border-radius: 18px; object-fit: cover; border: 1.5px solid #CBD5E1; display: block;">
                            @else
                                <div class="avatar-circle">{{ $initials }}</div>
                            @endif
                        </td>
                        <td style="vertical-align: top;">
                            <div class="profile-name">{{ $admin['name'] }}</div>
                            <div class="profile-handle">{{ '@' . $admin['username'] }}</div>
                            <div>
                                @foreach($admin['roles'] as $role)
                                    <span class="pill pill-sky">{{ $role }}</span>
                                @endforeach
                                @foreach($admin['units'] as $unit)
                                    <span class="pill pill-slate">{{ $unit }}</span>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                </table>
                <div style="margin-top: 7px; padding-top: 6px; border-top: 1px solid #E2E8F0; font-size: 7.3pt; color: #475569;">
                    <div><strong>Email:</strong> {{ $admin['email'] ?: '-' }} &nbsp;|&nbsp; <strong>WA:</strong> {{ $admin['no_wa'] ?: '-' }}</div>
                    @if(!empty($admin['sub_units']))
                        <div style="margin-top: 2px;"><strong>Layanan:</strong> {{ implode(', ', $admin['sub_units']) }}</div>
                    @endif
                </div>
            </div>
        </td>
        <td style="width: 48%;">
            <div class="status-card {{ $eval['tone'] }}">
                <div style="margin-bottom: 4px;">
                    <span class="pill {{ $tonePillClass }}">{{ mb_strtoupper($eval['label'], 'UTF-8') }}</span>
                </div>
                <div class="status-title">Diagnosa Beban &amp; Kinerja</div>
                <div style="font-size: 7.4pt; color: #334155;">{{ $eval['summary_text'] }}</div>
                @if(!empty($eval['reasons']))
                    <ul class="status-list">
                        @foreach($eval['reasons'] as $reason)
                            <li>{{ $reason }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </td>
    </tr>
</table>

<!-- 3 x 2 KPI Summary Cards -->
<table class="kpi-grid avoid-break">
    <tr>
        <td class="kpi-card kpi-amber">
            <div class="kpi-label">Tiket Aktif</div>
            <div class="kpi-value">{{ $ticketsSummary['active'] }}</div>
            <div class="kpi-sub">Tim: {{ $benchmark['team_avg_active'] }} &bull; Antre: {{ count($queue['queue'] ?? []) }}</div>
        </td>
        <td class="kpi-card kpi-emerald">
            <div class="kpi-label">Tiket Selesai</div>
            <div class="kpi-value">{{ $ticketsSummary['solved'] }}</div>
            <div class="kpi-sub">Dari {{ $ticketsSummary['total'] }} tiket &bull; Revisi {{ $ticketsSummary['revision_total'] }}x</div>
        </td>
        <td class="kpi-card kpi-blue">
            <div class="kpi-label">Kepatuhan SLA</div>
            <div class="kpi-value">{{ $sla['resolution_compliance'] !== null ? $sla['resolution_compliance'] . '%' : '-' }}</div>
            <div class="kpi-sub">Respon: {{ $sla['response_compliance'] !== null ? $sla['response_compliance'] . '%' : '-' }} &bull; {{ $sla['total_breaches'] }} breach</div>
        </td>
    </tr>
    <tr>
        <td class="kpi-card kpi-violet">
            <div class="kpi-label">Rating CSAT</div>
            <div class="kpi-value">{{ $csat['avg_rating'] !== null ? number_format($csat['avg_rating'], 2) . ' / 5' : '-' }}</div>
            <div class="kpi-sub">{{ $csat['total_reviews'] }} ulasan &bull; Tim: {{ $benchmark['team_avg_rating'] !== null ? number_format($benchmark['team_avg_rating'], 2) : '-' }}</div>
        </td>
        <td class="kpi-card kpi-rose">
            <div class="kpi-label">Skor Beban Kerja</div>
            <div class="kpi-value">{{ $workload['avg_score'] !== null ? $workload['avg_score'] . ' / 5' : '-' }}</div>
            <div class="kpi-sub">{{ $workload['heavy_count'] }} tiket berat &bull; {{ $workload['total_effort_hours'] }} jam</div>
        </td>
        <td class="kpi-card kpi-cyan">
            <div class="kpi-label">Platform Eksternal</div>
            <div class="kpi-value">{{ $external['total'] }}</div>
            <div class="kpi-sub">{{ $external['sources_count'] }} platform &bull; Tim: {{ $benchmark['team_avg_external'] }}</div>
        </td>
    </tr>
</table>

<!-- Activity Trend SVG Chart -->
@if(!empty($trendSvg))
    <div class="chart-card">
        <div class="chart-title">
            Tren Aktivitas {{ ($detail['trend']['granularity'] ?? 'monthly') === 'daily' ? 'Harian' : 'Bulanan' }}
        </div>
        <div class="chart-subtitle">
            Pergerakan tiket selesai, tiket aktif, dan kontribusi output platform eksternal pada periode {{ $periodePrint ?? 'aktif' }}
        </div>
        <img src="{{ $trendSvg }}" alt="Grafik Tren Aktivitas" style="width: 100%; height: auto; display: block;">
    </div>
@endif

<!-- Side-by-Side Analytics: Team Benchmark Chart + CSAT/Workload Distributions -->
<table class="layout-two-col avoid-break">
    <tr>
        <td style="width: 52%;">
            <div class="card">
                <div class="chart-title">Individu vs Rata-Rata Tim</div>
                <div class="chart-subtitle">Perbandingan relatif metrik utama pada filter yang sama</div>
                @if(!empty($benchmarkSvg))
                    <img src="{{ $benchmarkSvg }}" alt="Perbandingan Tim" style="width: 100%; height: auto; display: block; margin-bottom: 6px;">
                @endif
                <table class="data-table" style="margin-bottom: 0;">
                    <tbody>
                        <tr>
                            <td>Total Tiket Tertangani</td>
                            <td class="text-right font-bold">{{ $ticketsSummary['total'] }} tiket</td>
                        </tr>
                        <tr>
                            <td>Ditolak / Dibatalkan</td>
                            <td class="text-right">{{ $ticketsSummary['rejected'] }} tiket</td>
                        </tr>
                        <tr>
                            <td>Revisi Pekerjaan</td>
                            <td class="text-right">{{ $ticketsSummary['revision_total'] }}x ({{ $ticketsSummary['revised_tickets_count'] }} tiket)</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </td>
        <td style="width: 48%;">
            <div class="card">
                <div class="chart-title">Kecepatan SLA, Distribusi CSAT &amp; Beban</div>
                <div class="chart-subtitle">Waktu respon/penyelesaian bersih serta sebaran skor</div>

                <table style="width: 100%; border-collapse: separate; border-spacing: 4px 0; margin: 0 -4px 7px -4px;">
                    <tr>
                        <td style="width: 50%; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 3px; padding: 5px 7px;">
                            <div class="muted" style="font-size: 6.8pt;">Rata-rata Respon</div>
                            <div class="font-bold" style="font-size: 8.8pt; color: #0F172A;">{{ $formatMinutes($sla['avg_response_minutes']) }}</div>
                        </td>
                        <td style="width: 50%; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 3px; padding: 5px 7px;">
                            <div class="muted" style="font-size: 6.8pt;">Rata-rata Selesai</div>
                            <div class="font-bold" style="font-size: 8.8pt; color: #0F172A;">{{ $formatMinutes($sla['avg_resolution_minutes']) }}</div>
                        </td>
                    </tr>
                </table>

                <div style="font-size: 7.2pt; font-weight: bold; color: #334155; margin-bottom: 3px;">Sebaran Rating CSAT ({{ $csat['total_reviews'] }} ulasan)</div>
                <table style="width: 100%; border-collapse: collapse; margin-bottom: 6px;">
                    @foreach([5, 4, 3, 2, 1] as $star)
                        @php
                            $cCount = (int) ($csat['rating_distribution'][(string) $star] ?? $csat['rating_distribution'][$star] ?? 0);
                            $cPct = $csat['total_reviews'] > 0 ? (int) round(($cCount / $csat['total_reviews']) * 100) : 0;
                        @endphp
                        <tr>
                            <td style="width: 44px; font-size: 7pt; color: #475569; padding: 1px 0; white-space: nowrap;">{{ $star }} &#9733;</td>
                            <td style="padding: 1px 4px;">
                                <div class="progress-track">
                                    @if($cPct > 0)
                                        <div class="progress-fill-amber" style="width: {{ $cPct }}%;"></div>
                                    @endif
                                </div>
                            </td>
                            <td style="width: 24px; text-align: right; font-size: 7pt; font-weight: bold; color: #334155;">{{ $cCount }}</td>
                        </tr>
                    @endforeach
                </table>

                <div style="font-size: 7.2pt; font-weight: bold; color: #334155; margin-bottom: 3px;">Sebaran Skor Beban ({{ $workload['assessed_count'] }} dinilai)</div>
                <table style="width: 100%; border-collapse: collapse;">
                    @foreach([5, 4, 3, 2, 1] as $sc)
                        @php
                            $wCount = (int) ($workload['score_distribution'][(string) $sc] ?? $workload['score_distribution'][$sc] ?? 0);
                            $wPct = $workload['assessed_count'] > 0 ? (int) round(($wCount / $workload['assessed_count']) * 100) : 0;
                        @endphp
                        <tr>
                            <td style="width: 44px; font-size: 7pt; color: #475569; padding: 1px 0; white-space: nowrap;">Skor {{ $sc }}</td>
                            <td style="padding: 1px 4px;">
                                <div class="progress-track">
                                    @if($wPct > 0)
                                        <div class="{{ $sc >= 4 ? 'progress-fill-rose' : 'progress-fill-sky' }}" style="width: {{ $wPct }}%;"></div>
                                    @endif
                                </div>
                            </td>
                            <td style="width: 24px; text-align: right; font-size: 7pt; font-weight: bold; color: #334155;">{{ $wCount }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </td>
    </tr>
</table>

<!-- Top Services SVG Chart -->
@if(!empty($servicesSvg))
    <div class="chart-card">
        <div class="chart-title">Layanan Terbanyak Ditangani</div>
        <div class="chart-subtitle">Top 6 sub-unit layanan berdasarkan jumlah tiket periode aktif</div>
        <img src="{{ $servicesSvg }}" alt="Grafik Layanan Terbanyak" style="width: 100%; height: auto; display: block;">
    </div>
@endif

<!-- External Platform Summary & Latest Published Outputs -->
@if($external['total'] > 0)
    <div class="section-bar">Output Platform Eksternal ({{ $external['total'] }} Konten di {{ $external['sources_count'] }} Platform)</div>

    <table class="data-table avoid-break">
        <thead>
            <tr>
                <th style="width: 28%;">Platform</th>
                <th style="width: 57%;">Rincian Kategori</th>
                <th class="text-right" style="width: 15%;">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($external['by_source'] as $src)
                <tr>
                    <td class="font-bold">{{ $src['label'] }}</td>
                    <td>
                        {{ collect($src['categories'])->map(fn ($c) => $c['category'] . ': ' . $c['count'])->implode(' • ') }}
                    </td>
                    <td class="text-right font-bold">{{ $src['total'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if(!empty($external['items']))
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 14%;">Tanggal</th>
                    <th style="width: 20%;">Platform / Kategori</th>
                    <th style="width: 52%;">Judul Publikasi / Aktivitas</th>
                    <th style="width: 14%;">Pencatatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach(array_slice($external['items'], 0, 25) as $item)
                    <tr>
                        <td>{{ $item['published_at'] ? \Carbon\Carbon::parse($item['published_at'])->format('d M Y') : '-' }}</td>
                        <td>
                            <span class="pill pill-cyan">{{ $item['source_label'] }}</span><br>
                            <span class="muted">{{ $item['category'] }}</span>
                        </td>
                        <td>
                            <strong>{{ $item['title'] }}</strong>
                            @if(!empty($item['author_name']))
                                <br><span class="muted">Penulis: {{ $item['author_name'] }}</span>
                            @endif
                        </td>
                        <td>
                            @if(!empty($item['is_manual']))
                                <span class="pill pill-violet">Manual</span>
                            @else
                                <span class="pill pill-slate">Otomatis</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif

<!-- Ticket List -->
@if(!empty($detail['tickets']))
    <div class="section-bar">Daftar Tiket Periode Ini (Menampilkan maks 30 dari {{ $ticketsSummary['total'] }})</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 15%;">ID &amp; Tanggal</th>
                <th style="width: 31%;">Judul &amp; Layanan</th>
                <th style="width: 16%;">Pemohon</th>
                <th class="text-center" style="width: 12%;">Status</th>
                <th class="text-center" style="width: 10%;">SLA</th>
                <th class="text-center" style="width: 8%;">Beban</th>
                <th class="text-center" style="width: 8%;">CSAT</th>
            </tr>
        </thead>
        <tbody>
            @foreach(array_slice($detail['tickets'], 0, 30) as $t)
                @php
                    $norm = $t['normalized_status'] ?? strtolower((string) $t['status']);
                    $statusPill = match (true) {
                        in_array($norm, ['solve', 'selesai'], true) => 'pill-emerald',
                        $norm === 'open' => 'pill-sky',
                        in_array($norm, ['on_proses', 'waiting_approval', 'pending', 'need_revision'], true) => 'pill-amber',
                        default => 'pill-rose',
                    };
                @endphp
                <tr>
                    <td>
                        <strong>#TKT-{{ $t['formatted_id'] }}</strong><br>
                        <span class="muted">{{ $t['created_at_label'] }}</span>
                    </td>
                    <td>
                        <strong>{{ $t['title'] }}</strong><br>
                        <span class="muted">{{ $t['unit_nama'] }} &bull; {{ $t['layanan_nama'] }}</span>
                    </td>
                    <td>
                        {{ $t['requester_name'] }}<br>
                        <span class="muted">{{ $t['divisi_nama'] }}</span>
                    </td>
                    <td class="text-center">
                        <span class="pill {{ $statusPill }}">{{ strtoupper(str_replace('_', ' ', $t['status'])) }}</span>
                    </td>
                    <td class="text-center">
                        @if($t['sla_status'] === 'breached')
                            <span class="pill pill-rose">Terlambat</span>
                        @elseif($t['sla_status'] === 'on_time')
                            <span class="pill pill-emerald">Sesuai</span>
                        @elseif($t['sla_status'] === 'paused')
                            <span class="pill pill-amber">Dijeda</span>
                        @elseif($t['sla_status'] === 'in_progress')
                            <span class="pill pill-sky">Berjalan</span>
                        @else
                            <span class="muted">-</span>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($t['workload_score'] !== null)
                            <span class="pill {{ $t['workload_score'] >= 4 ? 'pill-rose' : 'pill-slate' }}">{{ $t['workload_score'] }}/5</span>
                        @else
                            <span class="muted">-</span>
                        @endif
                    </td>
                    <td class="text-center">
                        @if($t['csat_rating'] !== null)
                            <span class="pill pill-amber">{{ $t['csat_rating'] }}/5</span>
                        @else
                            <span class="muted">-</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<!-- Coordinator Workload Notes -->
@if(!empty($workload['recent_notes']))
    <div class="section-bar">Catatan Penilaian Beban Kerja Koordinator</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 18%;">Tiket</th>
                <th class="text-center" style="width: 14%;">Skor / Jam</th>
                <th style="width: 48%;">Catatan Koordinator</th>
                <th style="width: 20%;">Penilai</th>
            </tr>
        </thead>
        <tbody>
            @foreach(array_slice($workload['recent_notes'], 0, 10) as $wn)
                <tr>
                    <td>
                        <strong>#TKT-{{ $wn['formatted_id'] }}</strong><br>
                        <span class="muted">{{ $wn['ticket_title'] }}</span>
                    </td>
                    <td class="text-center">
                        <span class="pill {{ $wn['score'] >= 4 ? 'pill-rose' : 'pill-sky' }}">{{ $wn['score'] }}/5</span>
                        @if($wn['effort_hours'] !== null)
                            <br><span class="muted">{{ $wn['effort_hours'] }} jam</span>
                        @endif
                    </td>
                    <td>{{ $wn['note'] ?: '-' }}</td>
                    <td>
                        {{ $wn['assessor_name'] }}
                        @if(!empty($wn['assessed_at']))
                            <br><span class="muted">{{ $wn['assessed_at'] }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<!-- CSAT Reviews -->
@if(!empty($csat['reviews']))
    <div class="section-bar">Ulasan &amp; Komentar CSAT Terbaru (Maks 15)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 17%;">Tiket &amp; Tanggal</th>
                <th style="width: 23%;">Pemohon &amp; Layanan</th>
                <th class="text-center" style="width: 10%;">Rating</th>
                <th style="width: 50%;">Komentar Pengguna</th>
            </tr>
        </thead>
        <tbody>
            @foreach(array_slice($csat['reviews'], 0, 15) as $rev)
                <tr>
                    <td>
                        <strong>#TKT-{{ $rev['ticket_id'] }}</strong><br>
                        <span class="muted">{{ $rev['created_at'] }}</span>
                    </td>
                    <td>
                        <strong>{{ $rev['user_name'] }}</strong><br>
                        <span class="muted">{{ $rev['layanan_nama'] }}</span>
                    </td>
                    <td class="text-center">
                        <span class="pill pill-amber">{{ $rev['rating'] }} / 5</span>
                    </td>
                    <td style="font-style: italic; color: #334155;">{{ $rev['komentar'] ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<!-- Verification Signature Block -->
<table class="signature-table">
    <tr>
        <td>
            <div>Disiapkan Oleh,</div>
            <div class="signature-space"></div>
            <div class="signature-line">{{ $userName }}</div>
        </td>
        <td>
            <div>Mengetahui,</div>
            <div class="signature-space"></div>
            <div class="signature-line">Pimpinan Unit / Koordinator</div>
        </td>
    </tr>
</table>
</body>
</html>
