<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kinerja Individu</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        @page {
            size: A4 landscape;
            margin: 12mm 12mm 15mm 12mm;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            line-height: 1.35;
            color: #1E293B;
        }

        .running-footer {
            position: fixed;
            bottom: -10mm;
            left: 0;
            right: 0;
            height: 8mm;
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
            padding: 10px 14px;
            vertical-align: middle;
        }

        .logo-wrap {
            background: #FFFFFF;
            border-radius: 5px;
            padding: 4px;
            display: inline-block;
        }

        .logo-img {
            max-width: 44px;
            max-height: 44px;
            display: block;
        }

        .eyebrow {
            font-size: 6.8pt;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #7DD3FC;
            font-weight: bold;
            margin-bottom: 2px;
        }

        .title {
            font-size: 13.5pt;
            font-weight: bold;
            color: #FFFFFF;
            margin-bottom: 2px;
        }

        .subtitle {
            font-size: 7.8pt;
            color: #E2E8F0;
        }

        .meta-right {
            text-align: right;
            font-size: 7.2pt;
            color: #CBD5E1;
            line-height: 1.5;
        }

        /* Summary KPI Cards */
        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5px 0;
            margin: 0 -5px 10px -5px;
        }

        .summary-box {
            width: 14.28%;
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            border-top: 3px solid #0F294A;
            border-radius: 4px;
            padding: 7px 6px;
            text-align: center;
            vertical-align: middle;
        }

        .summary-box.green  { border-top-color: #059669; }
        .summary-box.amber  { border-top-color: #D97706; }
        .summary-box.red    { border-top-color: #E11D48; }
        .summary-box.teal   { border-top-color: #0F766E; }
        .summary-box.purple { border-top-color: #6D28D9; }
        .summary-box.cyan   { border-top-color: #0891B2; }

        .summary-value {
            font-size: 14pt;
            font-weight: bold;
            color: #0F294A;
        }

        .summary-value.green  { color: #166534; }
        .summary-value.amber  { color: #92400E; }
        .summary-value.teal   { color: #0F766E; }
        .summary-value.purple { color: #6D28D9; }
        .summary-value.cyan   { color: #0E7490; }

        .summary-label {
            font-size: 6.8pt;
            color: #64748B;
            margin-top: 2px;
        }

        /* Data Table */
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
            font-weight: bold;
            text-align: center;
            border: 1px solid #0F294A;
            padding: 6px 4px;
            font-size: 7pt;
        }

        .data-table td {
            border: 1px solid #CBD5E1;
            padding: 5px 4px;
            font-size: 7.2pt;
            vertical-align: middle;
        }

        .data-table tbody tr {
            page-break-inside: avoid;
        }

        .data-table tbody tr:nth-child(even) {
            background: #F8FAFC;
        }

        .text-left   { text-align: left !important; }
        .text-center { text-align: center; }
        .text-right  { text-align: right; }
        .text-bold   { font-weight: bold; }

        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 6.6pt;
            text-align: center;
        }

        .badge-green  { background: #DCFCE7; color: #166534; }
        .badge-amber  { background: #FEF3C7; color: #92400E; }
        .badge-red    { background: #FEE2E2; color: #991B1B; }
        .badge-blue   { background: #DBEAFE; color: #1E40AF; }
        .badge-purple { background: #EDE9FE; color: #6D28D9; }
        .badge-sky    { background: #E0F2FE; color: #0369A1; }
        .badge-slate  { background: #E2E8F0; color: #334155; }

        .total-row {
            background: #E2E8F0 !important;
            font-weight: bold;
            color: #0F172A;
        }

        .empty-msg {
            text-align: center;
            padding: 15px;
            color: #64748B;
            font-style: italic;
        }

        /* Signature block */
        .signature-block {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            page-break-inside: avoid;
        }

        .signature-block td {
            width: 33.33%;
            text-align: center;
            padding: 0 12px;
            font-size: 7.8pt;
            color: #334155;
        }

        .signature-title {
            margin-bottom: 36px;
        }

        .signature-line {
            display: inline-block;
            min-width: 150px;
            border-top: 1px solid #475569;
            padding: 4px 16px 0 16px;
            font-weight: bold;
            color: #0F172A;
        }
    </style>
</head>
<body>
@php
    $systemTitle = $systemName ?? 'HaloAPU';
@endphp

<!-- Running Footer -->
<div class="running-footer">
    <table>
        <tr>
            <td style="text-align: left;">{{ $systemTitle }} — Laporan Beban &amp; Kinerja Individu</td>
            <td style="text-align: right;">Dicetak {{ now()->format('d-m-Y H:i') }} WIB &bull; Halaman <span class="page-num"></span></td>
        </tr>
    </table>
</div>

<!-- Executive Masthead Banner -->
<table class="masthead">
    <tr>
        @if($logo)
            <td style="width: 8%;">
                <div class="logo-wrap">
                    <img src="{{ $logo }}" alt="Logo" class="logo-img">
                </div>
            </td>
        @endif
        <td style="width: {{ $logo ? '67%' : '75%' }};">
            <div class="eyebrow">{{ $systemTitle }} &bull; Sistem Helpdesk &amp; KPI Operasional</div>
            <div class="title">LAPORAN BEBAN &amp; KINERJA INDIVIDU</div>
            <div class="subtitle">
                Periode:
                @if($periodePrint)
                    <strong>{{ $periodePrint }}</strong>
                @else
                    <strong>Semua Periode</strong>
                @endif
                @if($filterPrint)
                    &nbsp;|&nbsp; Filter: {{ $filterPrint }}
                @endif
            </div>
        </td>
        <td style="width: 25%;" class="meta-right">
            Dicetak: {{ now()->format('d-m-Y H:i') }} WIB<br>
            Oleh: {{ $userName }}
        </td>
    </tr>
</table>

<!-- KPI Summary Cards (7 Balanced Cards) -->
<table class="summary-table">
    <tr>
        <td class="summary-box">
            <div class="summary-value">{{ $summary['totalOperators'] }}</div>
            <div class="summary-label">Total Individu</div>
        </td>
        <td class="summary-box">
            <div class="summary-value">{{ $summary['totalTickets'] }}</div>
            <div class="summary-label">Total Tiket Dikelola</div>
        </td>
        <td class="summary-box green">
            <div class="summary-value green">{{ $summary['totalSolved'] }}</div>
            <div class="summary-label">Tiket Selesai</div>
        </td>
        <td class="summary-box amber">
            <div class="summary-value amber">{{ $summary['totalActive'] }}</div>
            <div class="summary-label">Tiket Aktif</div>
        </td>
        <td class="summary-box teal">
            <div class="summary-value teal">{{ $summary['avgCompliance'] !== null ? $summary['avgCompliance'] . '%' : '-' }}</div>
            <div class="summary-label">Rata-rata Kepatuhan SLA</div>
        </td>
        <td class="summary-box purple">
            <div class="summary-value purple">{{ $summary['avgRating'] > 0 ? number_format($summary['avgRating'], 2) : '-' }}</div>
            <div class="summary-label">Rata-rata Rating CSAT</div>
        </td>
        <td class="summary-box cyan">
            <div class="summary-value cyan">{{ $summary['externalPublications'] ?? 0 }}</div>
            <div class="summary-label">Publikasi Web &amp; Eksternal</div>
        </td>
    </tr>
</table>

<!-- Data Table -->
<table class="data-table">
    <thead>
        <tr>
            <th style="width: 3%;">No</th>
            <th style="width: 12%;">Individu</th>
            <th style="width: 12%;">Unit Layanan</th>
            <th style="width: 7%;">Aktif</th>
            <th style="width: 7%;">Selesai</th>
            <th style="width: 8%;">Batal/Tolak</th>
            <th style="width: 7%;">Total</th>
            <th style="width: 10%;">Kepatuhan SLA</th>
            <th style="width: 9%;">Pelanggaran SLA</th>
            <th style="width: 9%;">Rating CSAT</th>
            <th style="width: 7%;">Ulasan</th>
            <th style="width: 9%;">Publikasi Web</th>
        </tr>
    </thead>
    <tbody>
        @forelse($operators as $index => $op)
            @php
                $perfStatus = $op['performance_status'] ?? null;
                $perfStatusKey = is_array($perfStatus) ? ($perfStatus['status_key'] ?? 'idle') : 'idle';
                $perfLabel = is_array($perfStatus) ? ($perfStatus['label'] ?? null) : null;
                $perfTone = is_array($perfStatus) ? ($perfStatus['tone'] ?? 'slate') : 'slate';
                $perfBadge = match ($perfTone) {
                    'rose' => 'badge-red',
                    'amber' => 'badge-amber',
                    'emerald' => 'badge-green',
                    'sky' => 'badge-sky',
                    default => 'badge-slate',
                };
            @endphp
            <tr>
                <td class="text-center">{{ $loop->iteration }}</td>
                <td class="text-left">
                    <strong>{{ $op['name'] }}</strong>
                    <br><span style="color:#64748B;font-size:6.5pt;">{{ '@' . $op['username'] }}</span>
                    @if($perfLabel && $perfStatusKey !== 'idle')
                        <br><span class="badge {{ $perfBadge }}" style="margin-top:2px; font-size:5.8pt;">{{ $perfLabel }}</span>
                    @endif
                </td>
                <td class="text-left">{{ $op['units'] ?: '-' }}</td>
                <td class="text-center">
                    @if($op['active_tickets'] > 0)
                        <span class="badge badge-amber">{{ $op['active_tickets'] }}</span>
                    @else
                        <span style="color:#94A3B8;">0</span>
                    @endif
                </td>
                <td class="text-center">
                    @if($op['solved_tickets'] > 0)
                        <span class="badge badge-green">{{ $op['solved_tickets'] }}</span>
                    @else
                        <span style="color:#94A3B8;">0</span>
                    @endif
                </td>
                <td class="text-center">
                    @if($op['rejected_tickets'] > 0)
                        <span class="badge badge-red">{{ $op['rejected_tickets'] }}</span>
                    @else
                        <span style="color:#94A3B8;">0</span>
                    @endif
                </td>
                <td class="text-center text-bold">{{ $op['total_tickets'] }}</td>
                <td class="text-center">
                    @php $sla = $op['resolution_compliance']; @endphp
                    @if($sla === null)
                        <span style="color:#94A3B8;">-</span>
                    @elseif($sla >= 90)
                        <span class="badge badge-green">{{ $sla }}%</span>
                    @elseif($sla >= 70)
                        <span class="badge badge-amber">{{ $sla }}%</span>
                    @else
                        <span class="badge badge-red">{{ $sla }}%</span>
                    @endif
                </td>
                <td class="text-center">
                    @if($op['resolution_breaches'] > 0)
                        <span class="badge badge-red">{{ $op['resolution_breaches'] }}</span>
                    @else
                        <span class="badge badge-green">0</span>
                    @endif
                </td>
                <td class="text-center">
                    @if($op['avg_rating'] !== null)
                        @php $r = $op['avg_rating']; @endphp
                        @if($r >= 4)
                            <span class="badge badge-green">{{ number_format($r, 2) }}</span>
                        @elseif($r >= 3)
                            <span class="badge badge-amber">{{ number_format($r, 2) }}</span>
                        @else
                            <span class="badge badge-red">{{ number_format($r, 2) }}</span>
                        @endif
                    @else
                        <span style="color:#94A3B8;">-</span>
                    @endif
                </td>
                <td class="text-center">{{ $op['total_reviews'] }}</td>
                <td class="text-center">
                    @if(($op['external_publications'] ?? 0) > 0)
                        <span class="badge badge-blue">{{ $op['external_publications'] }}</span>
                    @else
                        <span style="color:#94A3B8;">0</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="12" class="empty-msg">Tidak ada data untuk filter yang dipilih</td>
            </tr>
        @endforelse
    </tbody>
    @if(count($operators) > 0)
    <tfoot>
        <tr class="total-row">
            <td colspan="3" class="text-right" style="padding-right: 6px;">Total</td>
            <td class="text-center">{{ $totals['active'] }}</td>
            <td class="text-center">{{ $totals['solved'] }}</td>
            <td class="text-center">{{ $totals['rejected'] }}</td>
            <td class="text-center">{{ $totals['total'] }}</td>
            <td class="text-center">{{ $totals['avgCompliance'] !== null ? $totals['avgCompliance'] . '%' : '-' }}</td>
            <td class="text-center">{{ $totals['breaches'] }}</td>
            <td class="text-center">{{ $totals['avgRating'] > 0 ? number_format($totals['avgRating'], 2) : '-' }}</td>
            <td class="text-center">{{ $totals['reviews'] }}</td>
            <td class="text-center">{{ $totals['externalPublications'] ?? 0 }}</td>
        </tr>
    </tfoot>
    @endif
</table>

<!-- Tanda Tangan -->
<table class="signature-block">
    <tr>
        <td></td>
        <td></td>
        <td>
            <div class="signature-title">Dicetak oleh,</div>
            <div class="signature-line">{{ $userName }}</div>
        </td>
    </tr>
</table>
</body>
</html>
