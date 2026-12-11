<?php

namespace App\Console\Commands;

use App\Models\ExternalPublication;
use App\Services\ExternalPublications\ExternalAuthorMatcherService;
use App\Services\ExternalPublications\ExternalPublicationSyncService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncExternalPublicationsCommand extends Command
{
    protected $signature = 'publications:sync-external
        {--channel=berita,artikel : Daftar channel dipisah koma (berita,artikel,all)}
        {--max-pages=5 : Maksimal halaman per channel (0 = semua halaman)}
        {--full : Sinkron penuh tanpa berhenti dini di data lama}
        {--since= : Batas tanggal terlama format YYYY-MM-DD}
        {--rematch : Hanya cocokkan ulang penulis ke akun admin tanpa mengambil ulang dari web}';

    protected $description = 'Sinkronkan publikasi eksternal (alazharpeduli.or.id) dan cocokkan penulis ke akun Admin HaloAPU';

    public function handle(
        ExternalPublicationSyncService $syncService,
        ExternalAuthorMatcherService $matcher,
    ): int {
        if ((bool) $this->option('rematch')) {
            $updated = $matcher->rematchAll(ExternalPublication::SOURCE_ALAZHARPEDULI);
            $this->info("Pencocokan ulang selesai. {$updated} publikasi diperbarui.");

            return self::SUCCESS;
        }

        $sinceOption = trim((string) ($this->option('since') ?? ''));
        $since = null;
        if ($sinceOption !== '') {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $sinceOption)) {
                $this->error("Format --since tidak valid: '{$sinceOption}'. Gunakan YYYY-MM-DD.");

                return self::FAILURE;
            }
            try {
                $parsed = Carbon::createFromFormat('Y-m-d', $sinceOption);
                if (! $parsed || $parsed->format('Y-m-d') !== $sinceOption) {
                    $this->error("Tanggal --since tidak valid: '{$sinceOption}'.");

                    return self::FAILURE;
                }
                $since = $sinceOption;
            } catch (\Throwable) {
                $this->error("Tanggal --since tidak valid: '{$sinceOption}'.");

                return self::FAILURE;
            }
        }

        $rawChannels = (string) ($this->option('channel') ?? 'berita,artikel');
        $channels = array_values(array_filter(array_map('trim', explode(',', $rawChannels))));

        $rawMaxPages = $this->option('max-pages');
        $maxPages = ($rawMaxPages === null || $rawMaxPages === '' || (int) $rawMaxPages <= 0)
            ? null
            : (int) $rawMaxPages;

        $isFullRun = $maxPages === null || (bool) $this->option('full');
        if ($isFullRun && function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $showProgress = $maxPages === null || $maxPages > 10 || (bool) $this->option('full');

        try {
            $summary = $syncService->sync([
                'channels' => $channels,
                'max_pages' => $maxPages,
                'full' => (bool) $this->option('full'),
                'since' => $since,
                'on_page' => $showProgress
                    ? function (string $channel, int $page, int $lastPage, int $count): void {
                        if ($page === 1 || $page === $lastPage || $page % 10 === 0) {
                            $this->line("[{$channel}] Halaman {$page}/{$lastPage} ({$count} item)");
                        }
                    }
                : null,
            ]);
        } catch (\Throwable $e) {
            $this->error('Gagal sinkronisasi publikasi eksternal: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Sinkronisasi %s selesai (%s): %d halaman, %d diambil (%d baru, %d diperbarui), %d cocok admin, %d belum cocok.',
            $summary['source'],
            implode(',', $summary['channels']),
            $summary['pages_scanned'],
            $summary['fetched'],
            $summary['created'],
            $summary['updated'],
            $summary['matched'],
            $summary['unmatched'],
        ));

        return self::SUCCESS;
    }
}
