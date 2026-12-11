<?php

namespace App\Services;

class PdfChartSvgBuilder
{
    /**
     * Build a crisp vector SVG combo chart (stacked ticket bars + external output line) for DomPDF.
     *
     * @param  array{granularity?: string, points?: array<int, array<string, mixed>>}  $trend
     */
    public function buildActivityTrendSvg(array $trend, int $width = 680, int $height = 165): ?string
    {
        $points = $trend['points'] ?? [];
        if (empty($points)) {
            return null;
        }

        $hasAnyActivity = false;
        $rawMax = 0;
        foreach ($points as $pt) {
            $ticketStack = (int) ($pt['tickets_solved'] ?? 0) + (int) ($pt['tickets_active'] ?? 0);
            $ticketsTotal = (int) ($pt['tickets_total'] ?? 0);
            $ext = (int) ($pt['external_total'] ?? 0);
            if ($ticketsTotal > 0 || $ticketStack > 0 || $ext > 0) {
                $hasAnyActivity = true;
            }
            $rawMax = max($rawMax, $ticketStack, $ticketsTotal, $ext);
        }

        if (! $hasAnyActivity) {
            return null;
        }

        $niceMax = max(4, (int) (ceil(max(1, $rawMax) / 4) * 4));
        $padLeft = 34;
        $padRight = 18;
        $padTop = 34;
        $padBottom = 26;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;
        $count = count($points);
        $slotW = $plotW / max(1, $count);
        $barW = min(22.0, max(5.0, $slotW * 0.54));

        $parts = [];
        $parts[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$width}\" height=\"{$height}\" viewBox=\"0 0 {$width} {$height}\">";
        $parts[] = "<rect x=\"0\" y=\"0\" width=\"{$width}\" height=\"{$height}\" fill=\"#FFFFFF\" rx=\"4\" />";

        // Inline legend (top-right)
        $parts[] = '<rect x="335" y="7" width="8" height="8" rx="1.5" fill="#10B981" />';
        $parts[] = '<text x="347" y="14" font-family="DejaVu Sans" font-size="8.5" fill="#334155">Tiket Selesai</text>';
        $parts[] = '<rect x="422" y="7" width="8" height="8" rx="1.5" fill="#F59E0B" />';
        $parts[] = '<text x="434" y="14" font-family="DejaVu Sans" font-size="8.5" fill="#334155">Tiket Aktif</text>';
        $parts[] = '<line x1="498" y1="11" x2="512" y2="11" stroke="#0891B2" stroke-width="2.2" />';
        $parts[] = '<circle cx="505" cy="11" r="2.8" fill="#FFFFFF" stroke="#0891B2" stroke-width="1.6" />';
        $parts[] = '<text x="517" y="14" font-family="DejaVu Sans" font-size="8.5" fill="#334155">Output Eksternal</text>';

        // Horizontal gridlines & Y ticks
        $gridSteps = 4;
        for ($step = 0; $step <= $gridSteps; $step++) {
            $ratio = $step / $gridSteps;
            $y = round($padTop + $plotH * (1 - $ratio), 2);
            $val = (int) round($niceMax * $ratio);
            $dash = $step === 0 ? '' : ' stroke-dasharray="3,3"';
            $stroke = $step === 0 ? '#CBD5E1' : '#E2E8F0';
            $parts[] = "<line x1=\"{$padLeft}\" y1=\"{$y}\" x2=\"" . ($padLeft + $plotW) . "\" y2=\"{$y}\" stroke=\"{$stroke}\" stroke-width=\"1\"{$dash} />";
            $parts[] = "<text x=\"" . ($padLeft - 6) . "\" y=\"" . ($y + 3) . "\" font-family=\"DejaVu Sans\" font-size=\"8\" fill=\"#64748B\" text-anchor=\"end\">{$val}</text>";
        }

        // Thin out X labels cleanly on daily charts
        $labelStep = 1;
        if ($count > 22) {
            $labelStep = 3;
        } elseif ($count > 13) {
            $labelStep = 2;
        }

        $linePoints = [];
        $dotPrimitives = [];

        foreach ($points as $i => $pt) {
            $cx = round($padLeft + ($i + 0.5) * $slotW, 2);
            $barX = round($cx - ($barW / 2), 2);

            $solved = max(0, (int) ($pt['tickets_solved'] ?? 0));
            $active = max(0, (int) ($pt['tickets_active'] ?? 0));
            $ext = max(0, (int) ($pt['external_total'] ?? 0));

            $solvedH = ($solved / $niceMax) * $plotH;
            $activeH = ($active / $niceMax) * $plotH;
            $baseY = $padTop + $plotH;

            if ($solved > 0) {
                $ySolved = round($baseY - $solvedH, 2);
                $hSolved = round(max(1.5, $solvedH), 2);
                $parts[] = "<rect x=\"{$barX}\" y=\"{$ySolved}\" width=\"" . round($barW, 2) . "\" height=\"{$hSolved}\" fill=\"#10B981\" rx=\"1\" />";
            }

            if ($active > 0) {
                $yActive = round($baseY - $solvedH - $activeH, 2);
                $hActive = round(max(1.5, $activeH), 2);
                $parts[] = "<rect x=\"{$barX}\" y=\"{$yActive}\" width=\"" . round($barW, 2) . "\" height=\"{$hActive}\" fill=\"#F59E0B\" rx=\"1\" />";
            }

            $cy = round($baseY - ($ext / $niceMax) * $plotH, 2);
            $linePoints[] = "{$cx},{$cy}";

            if ($ext > 0 || $count <= 16) {
                $dotPrimitives[] = "<circle cx=\"{$cx}\" cy=\"{$cy}\" r=\"2.8\" fill=\"#FFFFFF\" stroke=\"#0891B2\" stroke-width=\"1.8\" />";
                if ($ext > 0 && ($count <= 14 || $i % $labelStep === 0)) {
                    $labelText = (string) $ext;
                    $labelW = max(14, (strlen($labelText) * 6) + 4);
                    $labelY = round(max($padTop - 8, $cy - 7), 2);
                    $rectX = round($cx - ($labelW / 2), 2);
                    $rectY = round($labelY - 8, 2);
                    $dotPrimitives[] = "<rect x=\"{$rectX}\" y=\"{$rectY}\" width=\"{$labelW}\" height=\"10\" fill=\"#FFFFFF\" fill-opacity=\"0.88\" rx=\"2\" />";
                    $dotPrimitives[] = "<text x=\"{$cx}\" y=\"{$labelY}\" font-family=\"DejaVu Sans\" font-size=\"7.5\" font-weight=\"bold\" fill=\"#0E7490\" text-anchor=\"middle\">{$labelText}</text>";
                }
            }

            if ($i % $labelStep === 0 || $i === ($count - 1)) {
                $xLabel = $this->esc($this->truncate((string) ($pt['label'] ?? $pt['key'] ?? ''), 8));
                $parts[] = "<text x=\"{$cx}\" y=\"" . ($height - 8) . "\" font-family=\"DejaVu Sans\" font-size=\"8\" fill=\"#475569\" text-anchor=\"middle\">{$xLabel}</text>";
            }
        }

        if (count($linePoints) >= 2) {
            $ptsAttr = implode(' ', $linePoints);
            $parts[] = "<polyline fill=\"none\" stroke=\"#0891B2\" stroke-width=\"2.2\" points=\"{$ptsAttr}\" />";
        }

        foreach ($dotPrimitives as $dot) {
            $parts[] = $dot;
        }

        $parts[] = '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode(implode('', $parts));
    }

    /**
     * Build a horizontal stacked bar chart for the top services handled by the operator.
     *
     * @param  array<int, array<string, mixed>>  $services
     */
    public function buildTopServicesSvg(array $services, int $width = 680): ?string
    {
        $rows = array_values(array_filter(
            array_slice($services, 0, 6),
            static fn (array $s): bool => (int) ($s['total'] ?? 0) > 0
        ));

        if (empty($rows)) {
            return null;
        }

        $rowHeight = 23;
        $padTop = 24;
        $padBottom = 10;
        $height = $padTop + (count($rows) * $rowHeight) + $padBottom;
        $labelW = 195;
        $rightPad = 42;
        $barMaxW = $width - $labelW - $rightPad;

        $maxVal = 1;
        foreach ($rows as $r) {
            $maxVal = max($maxVal, (int) ($r['total'] ?? 0));
        }

        $parts = [];
        $parts[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$width}\" height=\"{$height}\" viewBox=\"0 0 {$width} {$height}\">";
        $parts[] = "<rect x=\"0\" y=\"0\" width=\"{$width}\" height=\"{$height}\" fill=\"#FFFFFF\" rx=\"4\" />";

        // Legend
        $parts[] = '<rect x="465" y="6" width="8" height="8" rx="1.5" fill="#10B981" />';
        $parts[] = '<text x="477" y="13" font-family="DejaVu Sans" font-size="8.5" fill="#334155">Selesai</text>';
        $parts[] = '<rect x="528" y="6" width="8" height="8" rx="1.5" fill="#F59E0B" />';
        $parts[] = '<text x="540" y="13" font-family="DejaVu Sans" font-size="8.5" fill="#334155">Aktif / Lainnya</text>';

        foreach ($rows as $idx => $row) {
            $y = $padTop + ($idx * $rowHeight);
            $barY = $y + 4;
            $barH = 12;
            $total = (int) ($row['total'] ?? 0);
            $solved = min($total, max(0, (int) ($row['solved'] ?? 0)));
            $other = max(0, $total - $solved);

            $serviceName = $this->esc($this->truncate((string) ($row['service'] ?? '-'), 31));
            $parts[] = "<text x=\"" . ($labelW - 10) . "\" y=\"" . ($y + 13) . "\" font-family=\"DejaVu Sans\" font-size=\"8.5\" fill=\"#1E293B\" text-anchor=\"end\">{$serviceName}</text>";

            // Background track
            $parts[] = "<rect x=\"{$labelW}\" y=\"{$barY}\" width=\"{$barMaxW}\" height=\"{$barH}\" fill=\"#F1F5F9\" rx=\"2\" />";

            $solvedW = ($solved / $maxVal) * $barMaxW;
            $otherW = ($other / $maxVal) * $barMaxW;

            if ($solved > 0) {
                $parts[] = "<rect x=\"{$labelW}\" y=\"{$barY}\" width=\"" . round(max(2.0, $solvedW), 2) . "\" height=\"{$barH}\" fill=\"#10B981\" rx=\"2\" />";
            }

            if ($other > 0) {
                $otherX = round($labelW + $solvedW, 2);
                $parts[] = "<rect x=\"{$otherX}\" y=\"{$barY}\" width=\"" . round(max(2.0, $otherW), 2) . "\" height=\"{$barH}\" fill=\"#F59E0B\" rx=\"2\" />";
            }

            $totalEndX = round($labelW + $solvedW + $otherW + 6, 2);
            $parts[] = "<text x=\"{$totalEndX}\" y=\"" . ($y + 13) . "\" font-family=\"DejaVu Sans\" font-size=\"8.5\" font-weight=\"bold\" fill=\"#0F172A\">{$total}</text>";
        }

        $parts[] = '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode(implode('', $parts));
    }

    /**
     * Build a paired horizontal bar comparison chart: Individu vs Rata-Rata Tim.
     *
     * @param  array<string, mixed>  $detail
     */
    public function buildBenchmarkComparisonSvg(array $detail, int $width = 340, int $height = 175): string
    {
        $ts = $detail['ticketsSummary'] ?? [];
        $sla = $detail['sla'] ?? [];
        $csat = $detail['csat'] ?? [];
        $ext = $detail['external'] ?? [];
        $bm = $detail['teamBenchmark'] ?? [];

        $metrics = [
            [
                'label' => 'Tiket Aktif',
                'ind' => (float) ($ts['active'] ?? 0),
                'team' => (float) ($bm['team_avg_active'] ?? 0),
                'max' => max(5.0, (float) ($ts['active'] ?? 0), (float) ($bm['team_avg_active'] ?? 0) * 1.4),
                'indText' => (string) ((int) ($ts['active'] ?? 0)),
                'teamText' => (string) ($bm['team_avg_active'] ?? 0),
            ],
            [
                'label' => 'Tiket Selesai',
                'ind' => (float) ($ts['solved'] ?? 0),
                'team' => (float) ($bm['team_avg_solved'] ?? 0),
                'max' => max(5.0, (float) ($ts['solved'] ?? 0), (float) ($bm['team_avg_solved'] ?? 0) * 1.4),
                'indText' => (string) ((int) ($ts['solved'] ?? 0)),
                'teamText' => (string) ($bm['team_avg_solved'] ?? 0),
            ],
            [
                'label' => 'SLA Selesai',
                'ind' => $sla['resolution_compliance'] !== null ? (float) $sla['resolution_compliance'] : 0.0,
                'team' => $bm['team_avg_compliance'] !== null ? (float) $bm['team_avg_compliance'] : 0.0,
                'max' => 100.0,
                'indText' => $sla['resolution_compliance'] !== null ? $sla['resolution_compliance'] . '%' : '-',
                'teamText' => $bm['team_avg_compliance'] !== null ? $bm['team_avg_compliance'] . '%' : '-',
            ],
            [
                'label' => 'Rating CSAT',
                'ind' => $csat['avg_rating'] !== null ? (float) $csat['avg_rating'] : 0.0,
                'team' => $bm['team_avg_rating'] !== null ? (float) $bm['team_avg_rating'] : 0.0,
                'max' => 5.0,
                'indText' => $csat['avg_rating'] !== null ? number_format((float) $csat['avg_rating'], 2) : '-',
                'teamText' => $bm['team_avg_rating'] !== null ? number_format((float) $bm['team_avg_rating'], 2) : '-',
            ],
            [
                'label' => 'Eksternal',
                'ind' => (float) ($ext['total'] ?? 0),
                'team' => (float) ($bm['team_avg_external'] ?? 0),
                'max' => max(5.0, (float) ($ext['total'] ?? 0), (float) ($bm['team_avg_external'] ?? 0) * 1.4),
                'indText' => (string) ((int) ($ext['total'] ?? 0)),
                'teamText' => (string) ($bm['team_avg_external'] ?? 0),
            ],
        ];

        $labelW = 76;
        $valueW = 68;
        $barMaxW = $width - $labelW - $valueW - 8;
        $padTop = 24;
        $rowH = 29;

        $parts = [];
        $parts[] = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$width}\" height=\"{$height}\" viewBox=\"0 0 {$width} {$height}\">";
        $parts[] = "<rect x=\"0\" y=\"0\" width=\"{$width}\" height=\"{$height}\" fill=\"#FFFFFF\" />";

        // Legend
        $parts[] = '<rect x="76" y="6" width="8" height="6" rx="1" fill="#0284C7" />';
        $parts[] = '<text x="88" y="12" font-family="DejaVu Sans" font-size="8" fill="#0F172A" font-weight="bold">Individu</text>';
        $parts[] = '<rect x="145" y="6" width="8" height="6" rx="1" fill="#94A3B8" />';
        $parts[] = '<text x="157" y="12" font-family="DejaVu Sans" font-size="8" fill="#475569">Rata-rata Tim</text>';

        foreach ($metrics as $idx => $m) {
            $y = $padTop + ($idx * $rowH);
            $label = $this->esc($m['label']);
            $parts[] = "<text x=\"" . ($labelW - 8) . "\" y=\"" . ($y + 13) . "\" font-family=\"DejaVu Sans\" font-size=\"8\" fill=\"#334155\" text-anchor=\"end\">{$label}</text>";

            // Background tracks
            $parts[] = "<rect x=\"{$labelW}\" y=\"{$y}\" width=\"{$barMaxW}\" height=\"7\" fill=\"#F1F5F9\" rx=\"1.5\" />";
            $parts[] = "<rect x=\"{$labelW}\" y=\"" . ($y + 9) . "\" width=\"{$barMaxW}\" height=\"7\" fill=\"#F1F5F9\" rx=\"1.5\" />";

            $indW = min($barMaxW, ($m['ind'] / max(0.01, $m['max'])) * $barMaxW);
            $teamW = min($barMaxW, ($m['team'] / max(0.01, $m['max'])) * $barMaxW);

            if ($m['ind'] > 0) {
                $parts[] = "<rect x=\"{$labelW}\" y=\"{$y}\" width=\"" . round(max(2.0, $indW), 2) . "\" height=\"7\" fill=\"#0284C7\" rx=\"1.5\" />";
            }
            if ($m['team'] > 0) {
                $parts[] = "<rect x=\"{$labelW}\" y=\"" . ($y + 9) . "\" width=\"" . round(max(2.0, $teamW), 2) . "\" height=\"7\" fill=\"#94A3B8\" rx=\"1.5\" />";
            }

            $valX = $labelW + $barMaxW + 7;
            $parts[] = "<text x=\"{$valX}\" y=\"" . ($y + 7) . "\" font-family=\"DejaVu Sans\" font-size=\"7.5\" font-weight=\"bold\" fill=\"#0369A1\">" . $this->esc($m['indText']) . "</text>";
            $parts[] = "<text x=\"{$valX}\" y=\"" . ($y + 16) . "\" font-family=\"DejaVu Sans\" font-size=\"7.5\" fill=\"#64748B\">Tim " . $this->esc($m['teamText']) . "</text>";
        }

        $parts[] = '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode(implode('', $parts));
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function truncate(string $text, int $limit): string
    {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        return mb_substr($text, 0, max(1, $limit - 1), 'UTF-8') . '…';
    }
}
