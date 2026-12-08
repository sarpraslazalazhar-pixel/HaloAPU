<?php

namespace App\Console\Commands;

use App\Models\RoomVehicleBooking;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SyncBookingsFromTicketsCommand extends Command
{
    protected $signature = 'booking:sync-from-tickets
        {--dry-run : Tampilkan perubahan tanpa menyimpan ke database}
        {--ticket= : Hanya periksa/sinkronkan ID tiket tertentu}';

    protected $description = 'Sinkronkan data room_vehicle_bookings aktif agar sesuai dengan form_data tiket';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $ticketOption = $this->option('ticket');

        $query = RoomVehicleBooking::query()
            ->with(['ticket.subUnit'])
            ->whereNotIn('status', BookingService::INACTIVE_BOOKING_STATUSES)
            ->whereHas('ticket', function ($ticketQuery): void {
                $ticketQuery->whereNotIn('status', ['reject', 'dibatalkan']);
            });

        if ($ticketOption !== null && trim((string) $ticketOption) !== '') {
            $ticketId = (int) str_replace('-', '', trim((string) $ticketOption));
            $query->where('ticket_id', $ticketId);
        }

        $rows = [];
        $counts = [
            'sudah_sesuai' => 0,
            'dilewati_non_monitor' => 0,
            'dilewati_tanpa_konfigurasi' => 0,
            'dilewati_tidak_valid' => 0,
            'dilewati_bentrok' => 0,
            'dilewati_status_berubah' => 0,
        ];

        $query->chunkById(200, function ($bookings) use ($dry, &$rows, &$counts): void {
            foreach ($bookings as $booking) {
                $ticket = $booking->ticket;
                $subUnit = $ticket?->subUnit;

                if (! $ticket || ! $subUnit || ! $subUnit->is_monitored) {
                    $counts['dilewati_non_monitor']++;
                    continue;
                }

                if (BookingService::monitoredFieldIds($subUnit) === []) {
                    $counts['dilewati_tanpa_konfigurasi']++;
                    continue;
                }

                $formData = is_array($ticket->form_data) ? $ticket->form_data : [];
                $oldAsset = trim((string) $booking->nama_aset);
                $oldTipe = trim((string) $booking->tipe);
                $oldStart = $booking->tanggal_mulai ? Carbon::parse($booking->tanggal_mulai) : null;
                $oldEnd = $booking->tanggal_selesai ? Carbon::parse($booking->tanggal_selesai) : null;

                try {
                    $newAsset = BookingService::resolveAssetName(
                        $subUnit,
                        $formData,
                        $oldAsset,
                        requireConfiguredField: false,
                    );

                    if (BookingService::scheduleFieldIds($subUnit) !== []) {
                        $resolvedSchedule = BookingService::resolveScheduleFromFormData(
                            $subUnit,
                            $formData,
                            $oldStart,
                            $oldEnd,
                        );
                        $newStart = $resolvedSchedule['start'];
                        $newEnd = $resolvedSchedule['end'];
                    } elseif ($oldStart && $oldEnd) {
                        $newStart = $oldStart->copy();
                        $newEnd = $oldEnd->copy();
                    } else {
                        $counts['dilewati_tidak_valid']++;
                        $this->warn("Tiket #{$ticket->id}: jadwal booking tidak lengkap, dilewati.");
                        continue;
                    }
                } catch (ValidationException $e) {
                    $counts['dilewati_tidak_valid']++;
                    $firstError = collect($e->errors())->flatten()->first() ?? 'data form tidak valid';
                    $this->warn("Tiket #{$ticket->id}: {$firstError}, dilewati.");
                    continue;
                }

                $newTipe = filled($subUnit->monitor_kategori)
                    ? trim((string) $subUnit->monitor_kategori)
                    : ($oldTipe !== '' ? $oldTipe : 'Lainnya');

                $assetChanged = $oldAsset !== $newAsset;
                $tipeChanged = $oldTipe !== $newTipe;
                $scheduleChanged = ! $oldStart || ! $oldEnd
                    || ! $oldStart->equalTo($newStart)
                    || ! $oldEnd->equalTo($newEnd);

                if (! $assetChanged && ! $tipeChanged && ! $scheduleChanged) {
                    $counts['sudah_sesuai']++;
                    continue;
                }

                if ($dry) {
                    if (BookingService::hasConflict($newAsset, $newStart, $newEnd, (int) $booking->id, lockForUpdate: false)) {
                        $counts['dilewati_bentrok']++;
                        $this->warn("Tiket #{$ticket->id}: target aset \"{$newAsset}\" bentrok pada {$newStart->format('Y-m-d H:i')} - {$newEnd->format('Y-m-d H:i')}, dilewati.");
                        continue;
                    }
                } else {
                    $result = DB::transaction(function () use ($booking, $newAsset, $newTipe, $newStart, $newEnd, $scheduleChanged): string {
                        $locked = RoomVehicleBooking::query()->lockForUpdate()->find($booking->id);
                        if (! $locked || in_array(strtolower((string) $locked->status), BookingService::INACTIVE_BOOKING_STATUSES, true)) {
                            return 'inactive';
                        }

                        if (BookingService::hasConflict($newAsset, $newStart, $newEnd, (int) $locked->id, lockForUpdate: true)) {
                            return 'conflict';
                        }

                        $locked->update([
                            'tipe' => $newTipe,
                            'nama_aset' => $newAsset,
                            'tanggal_mulai' => $newStart,
                            'tanggal_selesai' => $newEnd,
                        ]);

                        if ($scheduleChanged) {
                            DB::afterCommit(static fn () => BookingService::forgetReminderCache((int) $locked->id));
                        }

                        return 'updated';
                    });

                    if ($result === 'inactive') {
                        $counts['dilewati_status_berubah']++;
                        continue;
                    }

                    if ($result === 'conflict') {
                        $counts['dilewati_bentrok']++;
                        $this->warn("Tiket #{$ticket->id}: target aset \"{$newAsset}\" bentrok pada {$newStart->format('Y-m-d H:i')} - {$newEnd->format('Y-m-d H:i')}, dilewati.");
                        continue;
                    }
                }

                $rows[] = [
                    $ticket->id,
                    $booking->id,
                    $oldAsset,
                    $newAsset,
                    $oldStart && $oldEnd ? $oldStart->format('Y-m-d H:i').' s/d '.$oldEnd->format('Y-m-d H:i') : '-',
                    $newStart->format('Y-m-d H:i').' s/d '.$newEnd->format('Y-m-d H:i'),
                ];
            }
        });

        if ($rows !== []) {
            $this->table(['Tiket', 'Booking', 'Aset Lama', 'Aset Baru', 'Jadwal Lama', 'Jadwal Baru'], $rows);
        }

        $skipped = $counts['dilewati_non_monitor']
            + $counts['dilewati_tanpa_konfigurasi']
            + $counts['dilewati_tidak_valid']
            + $counts['dilewati_bentrok']
            + $counts['dilewati_status_berubah'];

        $this->info(($dry ? '[DRY RUN] ' : '').count($rows).' booking disinkronkan, '.$skipped.' dilewati, '.$counts['sudah_sesuai'].' sudah sesuai.');

        $details = [];
        foreach ([
            'dilewati_non_monitor' => 'bukan sub-unit monitor',
            'dilewati_tanpa_konfigurasi' => 'field monitor belum dipetakan',
            'dilewati_tidak_valid' => 'data form tidak valid',
            'dilewati_bentrok' => 'bentrok jadwal',
            'dilewati_status_berubah' => 'status booking menjadi non-aktif',
            'sudah_sesuai' => 'sudah sesuai',
        ] as $key => $label) {
            if ($counts[$key] > 0) {
                $details[] = "{$label}: {$counts[$key]}";
            }
        }

        if ($details !== []) {
            $this->line('Rincian: '.implode('; ', $details).'.');
        }

        return self::SUCCESS;
    }
}
