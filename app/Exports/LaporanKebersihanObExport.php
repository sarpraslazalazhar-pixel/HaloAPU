<?php

namespace App\Exports;

use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Services\CleaningScheduleService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class LaporanKebersihanObExport implements FromArray, WithHeadings, WithColumnWidths, WithTitle, WithEvents, WithCustomStartCell, WithStrictNullComparison
{
    private const HEADER_ROW = 6;

    private const STATUS_LABELS = [
        CleaningLog::STATUS_IN_PROGRESS => 'Berjalan',
        CleaningLog::STATUS_ON_TIME => 'Tepat Waktu',
        CleaningLog::STATUS_LATE => 'Terlambat',
        CleaningLog::STATUS_MISSED => 'Terlewat',
    ];

    private const LATE_REASON_LABELS = [
        CleaningLog::LATE_PAST_DEADLINE => 'Lewat Batas Waktu',
        CleaningLog::LATE_EXCEEDED_DURATION => 'Melebihi Durasi Maks.',
        CleaningLog::LATE_BOTH => 'Lewat Batas Waktu & Durasi',
    ];

    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    /** @var array<string, mixed> */
    private array $resolvedFilters = [];

    /** @param array<string, mixed> $filters */
    public function __construct(
        private array $filters,
        private $admin,
        ?CleaningScheduleService $service = null,
    ) {
        $svc = $service ?? app(CleaningScheduleService::class);
        $monitor = $svc->buildMonitorData($this->filters, true);
        $this->resolvedFilters = $monitor['filters'];

        foreach ($monitor['items'] as $index => $item) {
            $schedule = $item['schedule'] ?? null;
            $window = $schedule
                ? substr((string) ($schedule['start_time'] ?? ''), 0, 5).' - '.substr((string) ($schedule['deadline_time'] ?? ''), 0, 5)
                : '-';

            $totalTasks = $item['total_items_count'] ?? (isset($item['items']) ? count($item['items']) : 0);
            $checkedTasks = $item['checked_items_count']
                ?? (isset($item['items']) ? collect($item['items'])->where('is_checked', true)->count() : 0);

            $this->rows[] = [
                $index + 1,
                $item['scheduled_date'] ?? '-',
                $item['area']['full_name'] ?? '-',
                $schedule['title'] ?? '-',
                $item['ob']['name'] ?? '-',
                $window,
                $item['scanned_at'] ?? '-',
                $item['completed_at'] ?? '-',
                $this->formatDuration($item['duration_seconds'] ?? null),
                self::STATUS_LABELS[$item['status']] ?? ($item['status'] ?? '-'),
                self::LATE_REASON_LABELS[$item['late_reason'] ?? ''] ?? '-',
                "{$checkedTasks}/{$totalTasks}",
                (int) ($item['photos_count'] ?? 0),
                ! empty($item['is_offline_submission']) ? 'Offline Sync' : 'Online',
                $item['notes'] ?? '-',
            ];
        }
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'No',
            'Tanggal',
            'Ruangan / Sub-Area',
            'Jadwal',
            'Petugas OB',
            'Jendela Waktu',
            'Scan Masuk',
            'Selesai',
            'Durasi',
            'Status',
            'Alasan Terlambat',
            'Tugas Selesai',
            'Jumlah Foto',
            'Sumber',
            'Catatan',
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,
            'B' => 13,
            'C' => 28,
            'D' => 22,
            'E' => 20,
            'F' => 15,
            'G' => 20,
            'H' => 20,
            'I' => 12,
            'J' => 15,
            'K' => 24,
            'L' => 13,
            'M' => 12,
            'N' => 14,
            'O' => 30,
        ];
    }

    public function title(): string
    {
        return 'Monitoring OB';
    }

    public function startCell(): string
    {
        return 'A'.self::HEADER_ROW;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = 'O';
                $headerRow = self::HEADER_ROW;
                $dataStartRow = $headerRow + 1;
                $totalRows = count($this->rows);
                $lastDataRow = $totalRows > 0 ? $dataStartRow + $totalRows - 1 : $dataStartRow;

                // Blok Judul (baris 1-4)
                $sheet->mergeCells("A1:{$lastCol}1");
                $sheet->setCellValue('A1', 'LAPORAN MONITORING KEBERSIHAN OB HALOAPU');
                $sheet->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => '1F3864']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(30);

                $sheet->mergeCells("A2:{$lastCol}2");
                $sheet->setCellValue('A2', 'Periode: '.$this->buildPeriodeLabel());
                $sheet->getStyle('A2')->applyFromArray([
                    'font' => ['size' => 11, 'italic' => true],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                $sheet->mergeCells("A3:{$lastCol}3");
                $sheet->setCellValue('A3', $this->buildFilterLabel());
                $sheet->getStyle('A3')->applyFromArray([
                    'font' => ['size' => 10, 'color' => ['rgb' => '555555']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                $sheet->mergeCells("A4:{$lastCol}4");
                $adminName = $this->admin->name ?? $this->admin->username ?? 'Admin';
                $sheet->setCellValue('A4', 'Dicetak: '.now()->format('d-m-Y H:i:s').' oleh '.$adminName);
                $sheet->getStyle('A4')->applyFromArray([
                    'font' => ['size' => 9, 'color' => ['rgb' => '888888']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                // Header Tabel
                $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']],
                    ],
                ]);
                $sheet->getRowDimension($headerRow)->setRowHeight(28);

                $sheet->freezePane("D{$dataStartRow}");
                $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$headerRow}");

                if ($totalRows > 0) {
                    $sheet->getStyle("A{$dataStartRow}:{$lastCol}{$lastDataRow}")->applyFromArray([
                        'borders' => [
                            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']],
                        ],
                        'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
                    ]);

                    foreach (['A', 'B', 'F', 'G', 'H', 'I', 'J', 'L', 'M', 'N'] as $col) {
                        $sheet->getStyle("{$col}{$dataStartRow}:{$col}{$lastDataRow}")
                            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }

                    $sheet->getStyle("C{$dataStartRow}:C{$lastDataRow}")->getAlignment()->setWrapText(true);
                    $sheet->getStyle("O{$dataStartRow}:O{$lastDataRow}")->getAlignment()->setWrapText(true);

                    for ($row = $dataStartRow; $row <= $lastDataRow; $row++) {
                        if (($row - $dataStartRow) % 2 === 1) {
                            $sheet->getStyle("A{$row}:{$lastCol}{$row}")->applyFromArray([
                                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F6FC']],
                            ]);
                        }

                        $statusVal = (string) $sheet->getCell("J{$row}")->getValue();
                        $this->applyStatusColor($sheet, "J{$row}", $statusVal);
                    }
                }

                // Baris Total
                $totalRow = $totalRows > 0 ? $lastDataRow + 1 : $dataStartRow;
                $sheet->mergeCells("A{$totalRow}:{$lastCol}{$totalRow}");
                $sheet->setCellValue("A{$totalRow}", "Total Log Kebersihan: {$totalRows}");
                $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'BFBFBF']],
                    ],
                ]);

                // Pengaturan Cetak A4 Landscape
                $pageSetup = $sheet->getPageSetup();
                $pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
                $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
                $pageSetup->setFitToWidth(1);
                $pageSetup->setFitToHeight(0);
                $pageSetup->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
                $sheet->getHeaderFooter()->setOddFooter('&LHaloAPU - Laporan Kebersihan OB&CHalaman &P dari &N&R'.now()->format('d/m/Y'));
            },
        ];
    }

    private function formatDuration(?int $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        return $hours > 0
            ? sprintf('%02d:%02d:%02d', $hours, $minutes, $secs)
            : sprintf('%02d:%02d', $minutes, $secs);
    }

    private function buildPeriodeLabel(): string
    {
        $from = $this->resolvedFilters['date_from'] ?? null;
        $to = $this->resolvedFilters['date_to'] ?? null;

        if ($from && $to && $from !== $to) {
            return Carbon::parse($from)->format('d M Y').' - '.Carbon::parse($to)->format('d M Y');
        }
        if ($from) {
            return Carbon::parse($from)->format('d M Y');
        }

        return 'Semua Periode';
    }

    private function buildFilterLabel(): string
    {
        $parts = [];

        if (! empty($this->resolvedFilters['status'])) {
            $st = $this->resolvedFilters['status'];
            $parts[] = 'Status = '.(self::STATUS_LABELS[$st] ?? $st);
        }
        if (! empty($this->resolvedFilters['area_id'])) {
            $area = CleaningArea::withTrashed()->find((int) $this->resolvedFilters['area_id']);
            if ($area) {
                $parts[] = 'Ruangan = '.$area->full_name;
            }
        }
        if (! empty($this->resolvedFilters['ob_admin_id'])) {
            $ob = Admin::find((int) $this->resolvedFilters['ob_admin_id']);
            if ($ob) {
                $parts[] = 'OB = '.($ob->name ?: $ob->username);
            }
        }
        if (! empty($this->resolvedFilters['search'])) {
            $parts[] = 'Kata kunci = '.$this->resolvedFilters['search'];
        }

        return $parts ? 'Filter: '.implode(' | ', $parts) : 'Tanpa filter tambahan';
    }

    private function applyStatusColor($sheet, string $cell, string $value): void
    {
        $map = [
            'Berjalan' => ['fill' => 'DBEAFE', 'font' => '1E40AF'],
            'Tepat Waktu' => ['fill' => 'DCFCE7', 'font' => '166534'],
            'Terlambat' => ['fill' => 'FEF3C7', 'font' => '92400E'],
            'Terlewat' => ['fill' => 'FEE2E2', 'font' => '991B1B'],
        ];

        if (isset($map[$value])) {
            $sheet->getStyle($cell)->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $map[$value]['fill']]],
                'font' => ['color' => ['rgb' => $map[$value]['font']], 'bold' => true],
            ]);
        }
    }
}
