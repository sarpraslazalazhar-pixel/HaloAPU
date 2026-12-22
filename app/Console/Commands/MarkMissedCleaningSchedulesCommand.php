<?php

namespace App\Console\Commands;

use App\Services\CleaningScheduleService;
use Illuminate\Console\Command;

class MarkMissedCleaningSchedulesCommand extends Command
{
    protected $signature = 'cleaning:mark-missed {--date= : Tanggal Y-m-d (default: kemarin & hari ini)} {--dry-run : Hanya hitung tanpa menyimpan}';

    protected $description = 'Tandai jadwal kebersihan OB yang melewati deadline tanpa penyelesaian sebagai missed';

    public function handle(CleaningScheduleService $service): int
    {
        $date = $this->option('date');
        if ($date !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            $this->error('Format --date harus Y-m-d.');

            return self::FAILURE;
        }

        $count = $service->markMissedSchedules(null, $date ?: null, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."Jadwal terlewat: {$count}");

        return self::SUCCESS;
    }
}
