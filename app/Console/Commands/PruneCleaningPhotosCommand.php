<?php

namespace App\Console\Commands;

use App\Services\CleaningScheduleService;
use Illuminate\Console\Command;

class PruneCleaningPhotosCommand extends Command
{
    protected $signature = 'cleaning:prune-photos {--days=90 : Hapus foto lebih lama dari N hari} {--dry-run : Hanya hitung tanpa menghapus}';

    protected $description = 'Hapus foto bukti kebersihan OB yang melewati masa simpan (log & checklist tetap disimpan)';

    public function handle(CleaningScheduleService $service): int
    {
        $days = (int) $this->option('days');
        if ($days < 1) {
            $this->error('--days minimal 1.');

            return self::FAILURE;
        }

        $result = $service->pruneOldPhotos($days, (bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."Foto dihapus: {$result['deleted']}, berkas sudah hilang: {$result['missing']}");

        return self::SUCCESS;
    }
}
