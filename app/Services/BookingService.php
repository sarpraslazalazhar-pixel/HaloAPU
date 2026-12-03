<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\RoomVehicleBooking;
use App\Models\Ticket;
use App\Models\TicketLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BookingService
{
    public const INACTIVE_BOOKING_STATUSES = ['reject', 'dibatalkan', 'selesai'];
    public const APPROVED_BOOKING_STATUSES = ['on_proses', 'disetujui', 'solve'];
    public const APPROVED_TICKET_STATUSES = ['on_proses', 'solve', 'selesai'];

    public static function isRoomBooking(?RoomVehicleBooking $booking): bool
    {
        if (! $booking) {
            return false;
        }

        return str_contains(strtolower(trim((string) $booking->tipe)), 'ruang');
    }

    public static function isBookingApproved(Ticket $ticket, RoomVehicleBooking $booking): bool
    {
        return in_array(strtolower((string) $booking->status), self::APPROVED_BOOKING_STATUSES, true)
            || in_array(strtolower((string) $ticket->status), self::APPROVED_TICKET_STATUSES, true);
    }

    public static function canActorFinish(Ticket $ticket, User|Admin $actor): bool
    {
        if ($actor instanceof User) {
            return $ticket->isOwnedByUser($actor);
        }

        return $ticket->isAccessibleBy($actor);
    }

    public static function canFinishEarly(Ticket $ticket, User|Admin $actor, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();
        $ticket->loadMissing('booking');
        $booking = $ticket->booking;

        if (! $booking || ! self::isRoomBooking($booking)) {
            return false;
        }

        if (! self::canActorFinish($ticket, $actor)) {
            return false;
        }

        if (in_array(strtolower((string) $booking->status), self::INACTIVE_BOOKING_STATUSES, true)) {
            return false;
        }

        if (in_array(strtolower((string) $ticket->status), ['reject', 'dibatalkan'], true)) {
            return false;
        }

        if (! self::isBookingApproved($ticket, $booking)) {
            return false;
        }

        if (! $booking->tanggal_mulai || ! $booking->tanggal_selesai) {
            return false;
        }

        $start = Carbon::parse($booking->tanggal_mulai);
        $end = Carbon::parse($booking->tanggal_selesai);

        return $start->lte($now) && $end->gt($now);
    }

    public static function finishEarly(Ticket $ticket, User|Admin $actor, ?string $catatan = null): Ticket
    {
        $actorName = $actor->name ?: $actor->username;
        $note = filled($catatan) ? trim((string) $catatan) : null;

        $updated = DB::transaction(function () use ($ticket, $actor, $actorName, $note): Ticket {
            $locked = Ticket::query()
                ->lockForUpdate()
                ->with(['booking', 'subUnit', 'user', 'createdByAdmin'])
                ->findOrFail($ticket->id);

            $booking = $locked->booking;
            if (! $booking) {
                throw new InvalidArgumentException('Tiket ini tidak memiliki jadwal peminjaman ruangan/kendaraan.');
            }

            if (! self::isRoomBooking($booking)) {
                throw new InvalidArgumentException('Penyelesaian lebih awal hanya berlaku untuk peminjaman ruangan.');
            }

            if (in_array(strtolower((string) $booking->status), self::INACTIVE_BOOKING_STATUSES, true)
                || in_array(strtolower((string) $locked->status), ['reject', 'dibatalkan'], true)) {
                throw new InvalidArgumentException('Jadwal pemakaian ruangan ini sudah selesai atau dibatalkan.');
            }

            if (! self::isBookingApproved($locked, $booking)) {
                throw new InvalidArgumentException('Booking ruangan belum disetujui sehingga tidak dapat diselesaikan.');
            }

            $now = Carbon::now();
            $start = Carbon::parse($booking->tanggal_mulai);
            $end = Carbon::parse($booking->tanggal_selesai);

            if ($now->lt($start)) {
                throw new InvalidArgumentException('Pemakaian ruangan belum dimulai. Gunakan fitur Batalkan jika ingin membatalkan jadwal.');
            }

            if ($now->gte($end)) {
                throw new InvalidArgumentException('Jadwal pemakaian ruangan ini sudah berakhir.');
            }

            $booking->update(['status' => 'selesai']);

            $logCatatan = "Pemakaian ruangan {$booking->nama_aset} diselesaikan lebih awal oleh {$actorName} pada {$now->format('H:i')} (jadwal awal sampai {$end->format('H:i')}).";
            if ($note !== null) {
                $logCatatan .= " — Catatan: {$note}";
            }

            TicketLog::create([
                'ticket_id' => $locked->id,
                'admin_id' => $actor instanceof Admin ? $actor->id : null,
                'aksi' => 'booking_selesai_awal',
                'catatan' => $logCatatan,
                'timestamp' => $now,
            ]);

            return $locked->fresh([
                'subUnit.formFields',
                'user',
                'createdByAdmin',
                'assignedAdmin',
                'diserahkanOlehAdmin:id,name,username',
                'penerimaAlatUser:id,name,username',
                'diterimaKembaliOlehAdmin:id,name,username',
                'logs.attachments',
                'logs.admin:id,name,username',
                'booking',
                'slaTracking',
            ]);
        });

        $ticket->setRawAttributes($updated->getAttributes(), true);
        $ticket->setRelations($updated->getRelations());

        return $updated;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function extractBookingSummary(Ticket $ticket, User|Admin|null $viewer = null, ?Carbon $now = null): ?array
    {
        $now ??= Carbon::now();
        $ticket->loadMissing('booking');
        $booking = $ticket->booking;

        if (! $booking) {
            return null;
        }

        $start = Carbon::parse($booking->tanggal_mulai);
        $end = Carbon::parse($booking->tanggal_selesai);
        $waktu = $start->isSameDay($end)
            ? $start->format('d M Y, H:i').' - '.$end->format('H:i')
            : $start->format('d M, H:i').' - '.$end->format('d M, H:i');

        $bookingStatus = strtolower((string) $booking->status);
        $ticketStatus = strtolower((string) $ticket->status);
        $isApproved = self::isBookingApproved($ticket, $booking);

        if ($bookingStatus === 'reject' || $ticketStatus === 'reject') {
            $statusLabel = 'Ditolak';
        } elseif ($bookingStatus === 'dibatalkan' || $ticketStatus === 'dibatalkan') {
            $statusLabel = 'Dibatalkan';
        } elseif ($bookingStatus === 'selesai' || $end->lte($now)) {
            $statusLabel = 'Selesai Digunakan';
        } elseif (! $isApproved) {
            $statusLabel = 'Menunggu Persetujuan';
        } elseif ($start->lte($now) && $end->gt($now)) {
            $statusLabel = 'Sedang Dipakai';
        } else {
            $statusLabel = 'Dipesan';
        }

        $isInactive = in_array($bookingStatus, self::INACTIVE_BOOKING_STATUSES, true)
            || in_array($ticketStatus, ['reject', 'dibatalkan'], true);

        return [
            'booking_id' => (int) $booking->id,
            'nama_aset' => $booking->nama_aset,
            'tipe' => $booking->tipe,
            'status' => $booking->status,
            'status_label' => $statusLabel,
            'waktu' => $waktu,
            'tanggal_mulai_iso' => $start->toIso8601String(),
            'tanggal_selesai_iso' => $end->toIso8601String(),
            'is_room' => self::isRoomBooking($booking),
            'is_active_now' => ! $isInactive && $start->lte($now) && $end->gt($now),
            'can_finish_early' => $viewer !== null && self::canFinishEarly($ticket, $viewer, $now),
        ];
    }
}
