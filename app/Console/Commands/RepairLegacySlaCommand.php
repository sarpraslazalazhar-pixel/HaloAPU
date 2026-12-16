<?php

namespace App\Console\Commands;

use App\Models\SlaConfig;
use App\Models\Ticket;
use App\Services\SlaCalculator;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairLegacySlaCommand extends Command
{
    protected $signature = 'sla:repair-legacy-priority
        {--dry-run : Tampilkan perubahan tanpa menyimpan ke database}
        {--ticket=* : Perbaiki paksa ID tiket tertentu (menerima format 123456789 atau 123-456-789) meski prioritasnya sudah kanonik}';

    protected $description = 'Normalisasi prioritas legacy/non-kanonik dan hitung ulang deadline serta status breach SLA (termasuk tiket selesai)';

    public function handle(SlaCalculator $calculator): int
    {
        SlaConfig::clearThresholdCache();

        $dry = (bool) $this->option('dry-run');
        $ticketOptions = (array) $this->option('ticket');
        $ticketIds = [];

        foreach ($ticketOptions as $rawId) {
            $cleaned = str_replace('-', '', trim((string) $rawId));
            if ($cleaned === '') {
                continue;
            }
            if (! ctype_digit($cleaned)) {
                $this->error("ID tiket tidak valid: {$rawId}");

                return self::FAILURE;
            }
            $ticketIds[] = (int) $cleaned;
        }
        $ticketIds = array_values(array_unique($ticketIds));

        $asOf = Carbon::now()->microsecond(0);
        $rows = [];
        $repairedCount = 0;
        $breachesCleared = 0;
        $foundIds = [];
        $counts = [
            'prioritas_tidak_dikenali' => 0,
            'tanpa_sla_tracking' => 0,
            'sudah_sesuai' => 0,
            'tidak_ditemukan' => 0,
        ];

        $query = Ticket::with('slaTracking');
        if ($ticketIds !== []) {
            $query->whereIn('id', $ticketIds);
        } else {
            $query->whereNotNull('priority')
                ->where('priority', '!=', '');
        }

        $query->chunkById(200, function ($tickets) use (
            $calculator,
            $dry,
            $ticketIds,
            $asOf,
            &$rows,
            &$repairedCount,
            &$breachesCleared,
            &$foundIds,
            &$counts
        ): void {
            foreach ($tickets as $ticket) {
                $foundIds[] = (int) $ticket->id;
                $rawPriority = $ticket->priority;
                $isCanonical = in_array($rawPriority, SlaConfig::CANONICAL_PRIORITIES, true);

                if ($ticketIds === [] && $isCanonical) {
                    continue;
                }

                if ($rawPriority === null || trim((string) $rawPriority) === '') {
                    $canonical = 'Sedang';
                    $priorityNeedsUpdate = false;
                    $wasNonCanonical = false;
                } else {
                    $canonical = SlaConfig::tryNormalizePriority($rawPriority);
                    if ($canonical === null) {
                        $counts['prioritas_tidak_dikenali']++;
                        $this->warn("Tiket #{$ticket->id}: prioritas '{$rawPriority}' tidak dikenali, dilewati.");
                        continue;
                    }
                    $priorityNeedsUpdate = ($rawPriority !== $canonical);
                    $wasNonCanonical = ! $isCanonical;
                }

                $sla = $ticket->slaTracking;
                $expected = null;
                $slaNeedsUpdate = false;

                if ($sla === null) {
                    $counts['tanpa_sla_tracking']++;
                } else {
                    $sla->setRelation('ticket', $ticket);
                    $expected = $calculator->previewLegacyPriorityRepair($sla, $canonical, $wasNonCanonical, $asOf);
                    $slaNeedsUpdate = $calculator->hasLegacyPriorityRepairChanges($sla, $expected);
                }

                if (! $priorityNeedsUpdate && ! $slaNeedsUpdate) {
                    $counts['sudah_sesuai']++;
                    continue;
                }

                $beforeDeadline = $sla?->sla_resolution_deadline?->copy();
                $afterDeadline = $expected ? $expected['sla_resolution_deadline'] : null;
                $beforeBreach = (bool) ($sla?->is_resolution_breached ?? false);
                $afterBreach = $expected ? (bool) $expected['is_resolution_breached'] : $beforeBreach;

                $clearedForTicket = $sla !== null && $expected !== null && (
                    ($sla->is_resolution_breached && ! $expected['is_resolution_breached'])
                    || ($sla->is_response_breached && ! $expected['is_response_breached'])
                );

                if (! $dry) {
                    DB::transaction(function () use (
                        $ticket,
                        $calculator,
                        $canonical,
                        $priorityNeedsUpdate,
                        $wasNonCanonical,
                        $asOf
                    ): void {
                        $lockedTicket = Ticket::lockForUpdate()->find($ticket->id);
                        if (! $lockedTicket) {
                            return;
                        }

                        if ($priorityNeedsUpdate) {
                            $lockedTicket->update(['priority' => $canonical]);
                        }

                        $lockedSla = $lockedTicket->slaTracking()->lockForUpdate()->first();
                        if ($lockedSla) {
                            $lockedSla->setRelation('ticket', $lockedTicket);
                            $calculator->repairLegacyPriorityTracking($lockedSla, $canonical, $wasNonCanonical, $asOf);
                        }
                    });
                }

                $repairedCount++;
                if ($clearedForTicket) {
                    $breachesCleared++;
                }

                $rows[] = [
                    $ticket->formatted_id ?? (string) $ticket->id,
                    (string) $ticket->status,
                    $priorityNeedsUpdate ? "{$rawPriority} -> {$canonical}" : $canonical,
                    $this->formatDeadlineTransition($beforeDeadline, $afterDeadline),
                    $sla === null ? '-' : $this->formatBreachTransition($beforeBreach, $afterBreach),
                    $this->describeRepair($priorityNeedsUpdate, $slaNeedsUpdate, $sla?->resolved_at !== null, $clearedForTicket),
                ];
            }
        });

        if ($ticketIds !== []) {
            $missingIds = array_diff($ticketIds, array_unique($foundIds));
            foreach ($missingIds as $missingId) {
                $counts['tidak_ditemukan']++;
                $this->warn("Tiket #{$missingId}: tidak ditemukan.");
            }
        }

        if ($rows !== []) {
            $this->table(
                ['Tiket', 'Status', 'Prioritas', 'Deadline Selesai', 'Breach Selesai', 'Keterangan'],
                $rows
            );
        }

        $skipped = $counts['prioritas_tidak_dikenali'] + $counts['tanpa_sla_tracking'] + $counts['tidak_ditemukan'];
        $prefix = $dry ? '[DRY RUN] ' : '';
        $this->info("{$prefix}{$repairedCount} tiket diperbaiki ({$breachesCleared} breach palsu dibersihkan), {$skipped} dilewati, {$counts['sudah_sesuai']} sudah sesuai.");

        $details = [];
        foreach ([
            'prioritas_tidak_dikenali' => 'prioritas tidak dikenali',
            'tanpa_sla_tracking' => 'tanpa SLA tracking',
            'sudah_sesuai' => 'sudah sesuai',
            'tidak_ditemukan' => 'tidak ditemukan',
        ] as $key => $label) {
            if ($counts[$key] > 0) {
                $details[] = "{$label}: {$counts[$key]}";
            }
        }
        if ($details !== []) {
            $this->line('Rincian dilewati/tidak berubah: '.implode('; ', $details).'.');
        }

        return self::SUCCESS;
    }

    private function formatDeadlineTransition(?Carbon $before, ?Carbon $after): string
    {
        $b = $before ? $before->format('Y-m-d H:i:s') : '-';
        $a = $after ? $after->format('Y-m-d H:i:s') : '-';

        return $b === $a ? $a : "{$b} -> {$a}";
    }

    private function formatBreachTransition(bool $before, bool $after): string
    {
        $b = $before ? 'Ya' : 'Tidak';
        $a = $after ? 'Ya' : 'Tidak';

        return $b === $a ? $a : "{$b} -> {$a}";
    }

    private function describeRepair(bool $priorityChanged, bool $slaChanged, bool $isResolved, bool $breachCleared): string
    {
        $parts = [];
        if ($priorityChanged) {
            $parts[] = 'Prioritas dinormalisasi';
        }
        if ($slaChanged) {
            $parts[] = $isResolved ? 'SLA dihitung ulang (tiket selesai)' : 'SLA dihitung ulang';
        }
        if ($breachCleared) {
            $parts[] = 'breach palsu dibersihkan';
        }

        return $parts !== [] ? implode(', ', $parts) : 'Tidak ada perubahan';
    }
}
