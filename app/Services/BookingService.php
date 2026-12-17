<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketLog;
use App\Models\User;
use App\Notifications\BookingUserConfirmationNotification;
use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class BookingService
{
    public const INACTIVE_BOOKING_STATUSES = ['reject', 'dibatalkan', 'selesai'];
    public const APPROVED_BOOKING_STATUSES = ['on_proses', 'disetujui', 'solve'];
    public const APPROVED_TICKET_STATUSES = ['on_proses', 'solve', 'selesai'];
    public const USER_CONFIRM_USE = 'confirmed_use';
    public const USER_CONFIRM_CANCEL = 'confirmed_cancel';

    public static function isRoomBooking(?RoomVehicleBooking $booking): bool
    {
        if (! $booking) {
            return false;
        }

        return str_contains(strtolower(trim((string) $booking->tipe)), 'ruang');
    }

    public static function isRoomOrVehicleBooking(?RoomVehicleBooking $booking, ?Ticket $ticket = null): bool
    {
        if (! $booking) {
            return false;
        }

        if ($ticket !== null && EquipmentLoanService::isLoanTicket($ticket) && ! self::isRoomBooking($booking)) {
            return false;
        }

        return true;
    }

    public static function isTicketRequester(Ticket $ticket, User|Admin $actor): bool
    {
        if ($actor instanceof User) {
            return $ticket->isOwnedByUser($actor);
        }

        return $ticket->isSubmittedBy($actor);
    }

    public static function canActorConfirmUse(Ticket $ticket, User|Admin $actor, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();
        $ticket->loadMissing(['booking', 'subUnit']);
        $booking = $ticket->booking;

        if (! $booking || ! self::isRoomOrVehicleBooking($booking, $ticket)) {
            return false;
        }

        if (! self::isTicketRequester($ticket, $actor)) {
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

        if (! $booking->tanggal_selesai) {
            return false;
        }

        return Carbon::parse($booking->tanggal_selesai)->gt($now);
    }

    public static function canActorConfirmCancel(Ticket $ticket, User|Admin $actor, ?Carbon $now = null): bool
    {
        $now ??= Carbon::now();
        $ticket->loadMissing(['booking', 'subUnit']);
        $booking = $ticket->booking;

        if (! $booking || ! self::isRoomOrVehicleBooking($booking, $ticket)) {
            return false;
        }

        if (! self::isTicketRequester($ticket, $actor)) {
            return false;
        }

        if (in_array(strtolower((string) $booking->status), self::INACTIVE_BOOKING_STATUSES, true)) {
            return false;
        }

        if (in_array(strtolower((string) $ticket->status), ['reject', 'dibatalkan'], true)) {
            return false;
        }

        if (! $booking->tanggal_selesai) {
            return false;
        }

        return Carbon::parse($booking->tanggal_selesai)->gt($now);
    }

    public static function confirmationLabel(?string $status): ?string
    {
        return match ($status) {
            self::USER_CONFIRM_USE => 'Terkonfirmasi Dipakai',
            self::USER_CONFIRM_CANCEL => 'Info Batal dari User',
            default => null,
        };
    }

    /**
     * Kumpulkan penerima notifikasi konfirmasi booking:
     * operator tertugas, admin unit & sub-unit kendaraan/ruangan (Admin GA), serta Superadmin.
     *
     * @return Collection<int, Admin>
     */
    public static function resolveBookingNotificationRecipients(Ticket $ticket, User|Admin $actor): Collection
    {
        $ticket->loadMissing('subUnit');
        $unitId = $ticket->unit_id ?? $ticket->subUnit?->unit_id;
        $subUnitId = $ticket->sub_unit_id;
        $assignedAdminId = $ticket->assigned_admin_id;

        return Admin::query()
            ->where(function (Builder $q) use ($assignedAdminId, $unitId, $subUnitId): void {
                if ($assignedAdminId !== null) {
                    $q->orWhere('id', $assignedAdminId);
                }

                if ($unitId !== null) {
                    $q->orWhereHas('units', fn (Builder $uq) => $uq->where('units.id', $unitId));
                }

                if ($subUnitId !== null) {
                    $q->orWhereHas('subUnits', fn (Builder $sq) => $sq->where('sub_units.id', $subUnitId));
                }

                $q->orWhereHas('roles', fn (Builder $rq) => $rq->whereIn('name', [
                    'superadmin',
                    'Super Admin',
                    'super_admin',
                    'Superadmin',
                ]))->orWhereRaw('LOWER(username) LIKE ?', ['%superadmin%']);
            })
            ->when($actor instanceof Admin, fn (Builder $q) => $q->where('id', '!=', $actor->id))
            ->get()
            ->unique('id')
            ->values();
    }

    public static function recordUserConfirmation(
        Ticket $ticket,
        User|Admin $actor,
        string $confirmationType,
        ?string $catatan = null,
    ): Ticket {
        if (! in_array($confirmationType, [self::USER_CONFIRM_USE, self::USER_CONFIRM_CANCEL], true)) {
            throw new InvalidArgumentException('Jenis konfirmasi booking tidak valid.');
        }

        $actorName = $actor->name ?: $actor->username;
        $note = filled($catatan) ? trim((string) $catatan) : null;

        /** @var array{ticket: Ticket, booking: RoomVehicleBooking} $result */
        $result = DB::transaction(function () use ($ticket, $actor, $actorName, $confirmationType, $note): array {
            $locked = Ticket::query()
                ->lockForUpdate()
                ->with(['booking', 'subUnit.unit', 'user', 'createdByAdmin'])
                ->findOrFail($ticket->id);

            $booking = $locked->booking;
            if (! $booking) {
                throw new InvalidArgumentException('Tiket ini tidak memiliki jadwal peminjaman ruangan/kendaraan.');
            }

            if (! self::isRoomOrVehicleBooking($booking, $locked)) {
                throw new InvalidArgumentException('Konfirmasi ini hanya berlaku untuk peminjaman ruangan atau kendaraan.');
            }

            if (! self::isTicketRequester($locked, $actor)) {
                throw new InvalidArgumentException('Hanya pembuat pengajuan yang dapat mengirim konfirmasi pemakaian atau pembatalan.');
            }

            if (in_array(strtolower((string) $booking->status), self::INACTIVE_BOOKING_STATUSES, true)
                || in_array(strtolower((string) $locked->status), ['reject', 'dibatalkan'], true)) {
                throw new InvalidArgumentException('Jadwal peminjaman ini sudah selesai atau dibatalkan.');
            }

            $now = Carbon::now();
            $end = Carbon::parse($booking->tanggal_selesai);
            if ($now->gte($end)) {
                throw new InvalidArgumentException('Masa jadwal peminjaman ini telah berakhir.');
            }

            if ($confirmationType === self::USER_CONFIRM_USE && ! self::isBookingApproved($locked, $booking)) {
                throw new InvalidArgumentException('Peminjaman belum disetujui sehingga pemakaian belum dapat dikonfirmasi.');
            }

            $booking->update([
                'user_confirmation_status' => $confirmationType,
                'user_confirmation_note' => $note,
                'user_confirmed_at' => $now,
                'user_confirmed_by_name' => $actorName,
            ]);

            $start = Carbon::parse($booking->tanggal_mulai);
            $waktu = $start->isSameDay($end)
                ? $start->format('d M Y, H:i').' - '.$end->format('H:i')
                : $start->format('d M Y, H:i').' - '.$end->format('d M Y, H:i');
            $jenis = str_contains(strtolower((string) $booking->tipe), 'kendaraan') ? 'kendaraan' : 'ruangan';

            if ($confirmationType === self::USER_CONFIRM_CANCEL) {
                $aksi = 'booking_confirm_cancel';
                $logCatatan = "Pemohon ({$actorName}) menginformasikan pembatalan {$jenis} {$booking->nama_aset} (jadwal {$waktu}).";
                if ($note !== null) {
                    $logCatatan .= " — Alasan: {$note}";
                }
            } else {
                $aksi = 'booking_confirm_use';
                $logCatatan = "Pemohon ({$actorName}) mengonfirmasi pemakaian {$jenis} {$booking->nama_aset} (jadwal {$waktu}).";
                if ($note !== null) {
                    $logCatatan .= " — Catatan: {$note}";
                }
            }

            TicketLog::create([
                'ticket_id' => $locked->id,
                'admin_id' => $actor instanceof Admin ? $actor->id : null,
                'aksi' => $aksi,
                'catatan' => $logCatatan,
                'timestamp' => $now,
            ]);

            $freshTicket = $locked->fresh([
                'subUnit.formFields',
                'subUnit.unit',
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

            return [
                'ticket' => $freshTicket,
                'booking' => $freshTicket->booking ?? $booking,
            ];
        });

        $updated = $result['ticket'];
        $booking = $result['booking'];

        $ticket->setRawAttributes($updated->getAttributes(), true);
        $ticket->setRelations($updated->getRelations());

        try {
            $recipients = self::resolveBookingNotificationRecipients($updated, $actor);
            if ($recipients->isNotEmpty()) {
                Notification::send(
                    $recipients,
                    new BookingUserConfirmationNotification($updated, $booking, $confirmationType, $actorName, $note)
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi konfirmasi booking user: '.$e->getMessage());
        }

        return $updated;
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
            'user_confirmation_status' => $booking->user_confirmation_status,
            'user_confirmation_label' => self::confirmationLabel($booking->user_confirmation_status),
            'user_confirmation_note' => $booking->user_confirmation_note,
            'user_confirmed_at' => $booking->user_confirmed_at?->toIso8601String(),
            'user_confirmed_by' => $booking->user_confirmed_by_name,
            'can_confirm_use' => $viewer !== null && self::canActorConfirmUse($ticket, $viewer, $now),
            'can_confirm_cancel' => $viewer !== null && self::canActorConfirmCancel($ticket, $viewer, $now),
        ];
    }

    /**
     * Selesaikan field ID tanggal selesai booking: prioritaskan mapping eksplisit
     * (`monitor_end_date_field_id`), dengan fallback deteksi field `tanggal`
     * berlabel akhir/selesai/kembali jika layanan belum memetakannya.
     *
     * @param  iterable<int|string, FormField>|null  $formFields
     * @param  array<string, mixed>  $formData
     */
    public static function resolveEndDateFieldId(
        SubUnit $subUnit,
        ?iterable $formFields = null,
        array $formData = [],
    ): ?string {
        $explicit = self::normalizeFieldId($subUnit->monitor_end_date_field_id);
        if ($explicit !== null) {
            return $explicit;
        }

        $dateFieldId = self::normalizeFieldId($subUnit->monitor_date_field_id);
        if ($dateFieldId === null) {
            return null;
        }

        $fields = self::resolveSubUnitFormFields($subUnit, $formFields);
        $endKeywords = ['selesai', 'kembali', 'akhir', 'sampai', 'end', 'pulang'];
        $firstCandidate = null;

        foreach ($fields as $field) {
            if (! $field instanceof FormField || $field->tipe_field !== 'tanggal') {
                continue;
            }

            $fieldId = (string) $field->id;
            if ($fieldId === $dateFieldId) {
                continue;
            }

            $label = strtolower(trim((string) $field->label));
            $matches = false;
            foreach ($endKeywords as $keyword) {
                if (str_contains($label, $keyword)) {
                    $matches = true;
                    break;
                }
            }
            if (! $matches) {
                continue;
            }

            $firstCandidate ??= $fieldId;

            if ($formData === [] || FormFieldDateValidator::isFieldVisible($field, $formData)) {
                return $fieldId;
            }
        }

        return $firstCandidate;
    }

    /**
     * Daftar ID field formulir termonitor milik sub-unit (aset & jadwal).
     *
     * @param  iterable<int|string, FormField>|null  $formFields
     * @return array<int, string>
     */
    public static function monitoredFieldIds(SubUnit $subUnit, ?iterable $formFields = null): array
    {
        return self::uniqueFieldIds([
            $subUnit->monitor_asset_field_id,
            $subUnit->monitor_date_field_id,
            self::resolveEndDateFieldId($subUnit, $formFields),
            $subUnit->monitor_start_field_id,
            $subUnit->monitor_end_field_id,
        ]);
    }

    /**
     * Daftar ID field formulir jadwal (tanggal & jam) milik sub-unit termonitor.
     *
     * @param  iterable<int|string, FormField>|null  $formFields
     * @return array<int, string>
     */
    public static function scheduleFieldIds(SubUnit $subUnit, ?iterable $formFields = null): array
    {
        return self::uniqueFieldIds([
            $subUnit->monitor_date_field_id,
            self::resolveEndDateFieldId($subUnit, $formFields),
            $subUnit->monitor_start_field_id,
            $subUnit->monitor_end_field_id,
        ]);
    }

    /**
     * Cek apakah aset sudah dibooking pada rentang waktu yang beririsan.
     */
    public static function hasConflict(
        string $assetName,
        Carbon $startDT,
        Carbon $endDT,
        ?int $excludeBookingId = null,
        bool $lockForUpdate = false,
    ): bool {
        $normalizedAsset = trim($assetName);
        if ($normalizedAsset === '') {
            return false;
        }

        $query = RoomVehicleBooking::query()
            ->where('nama_aset', $normalizedAsset)
            ->whereNotIn('status', self::INACTIVE_BOOKING_STATUSES)
            ->whereHas('ticket', function ($ticketQuery): void {
                $ticketQuery->whereNotIn('status', ['reject', 'dibatalkan']);
            })
            ->where('tanggal_mulai', '<', $endDT)
            ->where('tanggal_selesai', '>', $startDT);

        if ($excludeBookingId !== null) {
            $query->where('id', '!=', $excludeBookingId);
        }

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }

    /**
     * Ambil nama aset ter-normalisasi dari form_data sub-unit termonitor.
     *
     * @param  array<string, mixed>  $formData
     *
     * @throws ValidationException
     */
    public static function resolveAssetName(
        SubUnit $subUnit,
        array $formData,
        ?string $fallbackAssetName = null,
        bool $requireConfiguredField = false,
    ): string {
        $assetFieldId = self::normalizeFieldId($subUnit->monitor_asset_field_id);
        if ($assetFieldId === null) {
            return trim((string) ($fallbackAssetName ?: $subUnit->nama_layanan ?: 'Aset Tidak Diketahui'));
        }

        $rawAsset = $formData[$assetFieldId] ?? null;
        if (self::isFilledScalar($rawAsset)) {
            return trim((string) $rawAsset);
        }

        if (! $requireConfiguredField && $fallbackAssetName !== null && trim($fallbackAssetName) !== '') {
            return trim($fallbackAssetName);
        }

        throw ValidationException::withMessages([
            'form_data.'.$assetFieldId => 'Aset peminjaman wajib dipilih.',
        ]);
    }

    /**
     * Hitung rentang waktu booking (tanggal_mulai, tanggal_selesai) dari form_data.
     *
     * @param  array<string, mixed>  $formData
     * @param  iterable<int|string, FormField>|null  $formFields
     * @return array{start: Carbon, end: Carbon}
     *
     * @throws ValidationException
     */
    public static function resolveScheduleFromFormData(
        SubUnit $subUnit,
        array $formData,
        ?Carbon $fallbackStart = null,
        ?Carbon $fallbackEnd = null,
        ?iterable $formFields = null,
    ): array {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $tz = new DateTimeZone($timezone);

        $fields = self::resolveSubUnitFormFields($subUnit, $formFields);
        $fieldsById = [];
        foreach ($fields as $field) {
            if ($field instanceof FormField) {
                $fieldsById[(string) $field->id] = $field;
            }
        }

        $dateFieldId = self::normalizeFieldId($subUnit->monitor_date_field_id);
        $endDateFieldId = self::resolveEndDateFieldId($subUnit, $fields, $formData);
        $startFieldId = self::normalizeFieldId($subUnit->monitor_start_field_id);
        $endFieldId = self::normalizeFieldId($subUnit->monitor_end_field_id);

        if ($dateFieldId !== null) {
            $rawStartDate = $formData[$dateFieldId] ?? null;
            if (! self::isFilledScalar($rawStartDate)) {
                throw ValidationException::withMessages([
                    'form_data.'.$dateFieldId => 'Tanggal mulai peminjaman wajib diisi.',
                ]);
            }

            $startDateStr = FormFieldDateValidator::normalizeDateValue((string) $rawStartDate);
            if ($startDateStr === null) {
                throw ValidationException::withMessages([
                    'form_data.'.$dateFieldId => 'Format tanggal mulai peminjaman tidak valid.',
                ]);
            }

            $endDateStr = $startDateStr;
            if ($endDateFieldId !== null) {
                $endDateField = $fieldsById[$endDateFieldId] ?? null;
                $endDateVisible = $endDateField === null
                    || FormFieldDateValidator::isFieldVisible($endDateField, $formData);

                if ($endDateVisible) {
                    $rawEndDate = $formData[$endDateFieldId] ?? null;
                    if ($rawEndDate !== null && ! is_scalar($rawEndDate)) {
                        throw ValidationException::withMessages([
                            'form_data.'.$endDateFieldId => 'Format tanggal selesai peminjaman tidak valid.',
                        ]);
                    }

                    if (self::isFilledScalar($rawEndDate)) {
                        $normalizedEnd = FormFieldDateValidator::normalizeDateValue((string) $rawEndDate);
                        if ($normalizedEnd === null) {
                            throw ValidationException::withMessages([
                                'form_data.'.$endDateFieldId => 'Format tanggal selesai peminjaman tidak valid.',
                            ]);
                        }
                        $endDateStr = $normalizedEnd;
                    }
                }
            }

            $startDay = Carbon::createFromFormat('!Y-m-d', $startDateStr, $tz);
            $endDay = Carbon::createFromFormat('!Y-m-d', $endDateStr, $tz);
            if ($endDay->lt($startDay)) {
                $errField = $endDateFieldId ?? $dateFieldId;
                throw ValidationException::withMessages([
                    'form_data.'.$errField => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
                ]);
            }

            $startClock = self::resolveClockField(
                $startFieldId,
                $formData,
                $fallbackStart?->copy()->timezone($tz)->format('H:i:s') ?? '00:00:00',
                'Waktu mulai peminjaman wajib diisi.',
                'Format waktu mulai peminjaman tidak valid.',
                $tz
            );
            $endClock = self::resolveClockField(
                $endFieldId,
                $formData,
                $fallbackEnd?->copy()->timezone($tz)->format('H:i:s') ?? '23:59:59',
                'Waktu selesai peminjaman wajib diisi.',
                'Format waktu selesai peminjaman tidak valid.',
                $tz
            );

            $startDT = Carbon::createFromFormat('!Y-m-d H:i:s', "{$startDateStr} {$startClock}", $tz);
            $endDT = Carbon::createFromFormat('!Y-m-d H:i:s', "{$endDateStr} {$endClock}", $tz);
        } else {
            if ($startFieldId === null || $endFieldId === null) {
                if ($fallbackStart && $fallbackEnd) {
                    $startDT = $fallbackStart->copy()->timezone($tz);
                    $endDT = $fallbackEnd->copy()->timezone($tz);
                } else {
                    throw ValidationException::withMessages([
                        'form_data' => 'Konfigurasi field waktu peminjaman pada layanan belum lengkap.',
                    ]);
                }
            } else {
                $startDT = self::resolveDateTimeField(
                    $startFieldId,
                    $formData,
                    'Waktu mulai peminjaman wajib diisi.',
                    'Format waktu mulai peminjaman tidak valid.',
                    $tz
                );
                $endDT = self::resolveDateTimeField(
                    $endFieldId,
                    $formData,
                    'Waktu selesai peminjaman wajib diisi.',
                    'Format waktu selesai peminjaman tidak valid.',
                    $tz
                );
            }
        }

        if ($endDT->lte($startDT)) {
            $errField = $endFieldId ?? $startFieldId ?? $endDateFieldId ?? $dateFieldId;
            $errKey = $errField !== null ? 'form_data.'.$errField : 'form_data';
            throw ValidationException::withMessages([
                $errKey => 'Waktu selesai harus lebih besar dari waktu mulai.',
            ]);
        }

        return [
            'start' => $startDT,
            'end' => $endDT,
        ];
    }

    /**
     * Resolusi & validasi lengkap (termasuk anti-lampau dan cek bentrok) untuk
     * pembuatan booking baru pada semua jalur (Web Wizard, Admin, Bulk, dan Mobile API).
     *
     * @param  array<string, mixed>  $formData
     * @param  iterable<int|string, FormField>|null  $formFields
     * @return array{asset_name: string, tipe: string, start: Carbon, end: Carbon}
     *
     * @throws ValidationException
     */
    public static function resolveBookingForCreation(
        SubUnit $subUnit,
        array $formData,
        ?iterable $formFields = null,
        ?Carbon $now = null,
        bool $lockForUpdate = true,
    ): array {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $tz = new DateTimeZone($timezone);
        $currentNow = ($now ? $now->copy() : Carbon::now($tz))->timezone($tz);

        $fields = self::resolveSubUnitFormFields($subUnit, $formFields);
        $assetFieldId = self::normalizeFieldId($subUnit->monitor_asset_field_id);
        $dateFieldId = self::normalizeFieldId($subUnit->monitor_date_field_id);
        $startFieldId = self::normalizeFieldId($subUnit->monitor_start_field_id);
        $endFieldId = self::normalizeFieldId($subUnit->monitor_end_field_id);

        $assetName = self::resolveAssetName(
            $subUnit,
            $formData,
            'Aset Tidak Diketahui',
            requireConfiguredField: $assetFieldId !== null,
        );

        $useDateTimeFallback = $dateFieldId === null && ($startFieldId === null || $endFieldId === null);
        $resolved = self::resolveScheduleFromFormData(
            $subUnit,
            $formData,
            $useDateTimeFallback ? $currentNow->copy() : null,
            $useDateTimeFallback ? $currentNow->copy()->addHour() : null,
            $fields,
        );

        $startDT = $resolved['start'];
        $endDT = $resolved['end'];

        $isDateOnlySchedule = $dateFieldId !== null && $startFieldId === null;
        $isPastStart = $isDateOnlySchedule
            ? $startDT->copy()->startOfDay()->lt($currentNow->copy()->startOfDay())
            : $startDT->lt($currentNow->copy()->subMinutes(5));

        if ($isPastStart) {
            $errField = $dateFieldId ?? $startFieldId;
            $errKey = $errField !== null ? 'form_data.'.$errField : 'form_data';
            throw ValidationException::withMessages([
                $errKey => 'Tanggal atau waktu mulai tidak boleh di masa lalu.',
            ]);
        }

        if (self::hasConflict($assetName, $startDT, $endDT, null, lockForUpdate: $lockForUpdate)) {
            $errKey = $assetFieldId !== null ? 'form_data.'.$assetFieldId : 'form_data';
            throw ValidationException::withMessages([
                $errKey => 'Aset ini sudah dipesan pada jam tersebut.',
            ]);
        }

        $tipe = filled($subUnit->monitor_kategori)
            ? trim((string) $subUnit->monitor_kategori)
            : 'Lainnya';

        return [
            'asset_name' => $assetName,
            'tipe' => $tipe,
            'start' => $startDT,
            'end' => $endDT,
        ];
    }

    /**
     * Ekspansi daftar booking ke setiap tanggal aktif di dalam jendela kalender
     * (`windowStart`..`windowEnd`) sehingga booking berhari-hari muncul pada setiap
     * tanggalnya masing-masing (hari ke-1 s/d hari terakhir).
     *
     * @param  Collection<int, RoomVehicleBooking>  $bookings
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    public static function expandBookingsByDate(
        Collection $bookings,
        Carbon $windowStart,
        Carbon $windowEnd,
        ?string $timezone = null,
    ): Collection {
        $tz = new DateTimeZone($timezone ?? (string) config('app.timezone', 'Asia/Jakarta'));
        $windowStartDay = $windowStart->copy()->timezone($tz)->startOfDay();
        $windowEndDay = $windowEnd->copy()->timezone($tz)->startOfDay();

        /** @var array<string, array<int, array<string, mixed>>> $buckets */
        $buckets = [];

        foreach ($bookings as $booking) {
            if (! $booking->tanggal_mulai || ! $booking->tanggal_selesai) {
                continue;
            }

            $start = Carbon::parse($booking->tanggal_mulai)->timezone($tz);
            $end = Carbon::parse($booking->tanggal_selesai)->timezone($tz);
            if ($end->lt($start)) {
                $end = $start->copy();
            }

            $firstDay = $start->copy()->startOfDay();
            $endsAtMidnight = $end->gt($start) && $end->format('H:i:s') === '00:00:00';
            $lastDay = $endsAtMidnight
                ? $end->copy()->subSecond()->startOfDay()
                : $end->copy()->startOfDay();

            $totalDays = (int) $firstDay->diffInDays($lastDay) + 1;
            $isMultiDay = $totalDays > 1;
            $rentangLengkap = $isMultiDay
                ? $start->format('d M H:i').' - '.$end->format('d M H:i')
                : $start->format('H:i').' - '.$end->format('H:i');

            $cursor = ($firstDay->gt($windowStartDay) ? $firstDay : $windowStartDay)->copy();
            $limit = ($lastDay->lt($windowEndDay) ? $lastDay : $windowEndDay)->copy();
            if ($cursor->gt($limit)) {
                continue;
            }

            while ($cursor->lte($limit)) {
                $dateKey = $cursor->format('Y-m-d');
                $dayIndex = (int) $firstDay->diffInDays($cursor) + 1;
                $isFirstDay = $cursor->isSameDay($firstDay);
                $isLastDay = $cursor->isSameDay($lastDay);

                $dayStart = $isFirstDay ? $start->format('H:i') : '00:00';
                if (! $isLastDay) {
                    $dayEnd = '23:59';
                } elseif ($endsAtMidnight) {
                    $dayEnd = '23:59';
                } else {
                    $dayEnd = $end->format('H:i');
                }

                $isFullDay = $isMultiDay && $dayStart === '00:00' && $dayEnd === '23:59';
                $waktuHariIni = $isFullDay ? 'Sepanjang hari' : "{$dayStart} - {$dayEnd}";

                $buckets[$dateKey][] = [
                    'booking' => $booking,
                    'date' => $dateKey,
                    'is_multi_day' => $isMultiDay,
                    'day_index' => $dayIndex,
                    'total_days' => $totalDays,
                    'day_start_time' => $dayStart,
                    'day_end_time' => $dayEnd,
                    'is_full_day' => $isFullDay,
                    'waktu_hari_ini' => $waktuHariIni,
                    'rentang_lengkap' => $rentangLengkap,
                    '_sort_start_ts' => $start->getTimestamp(),
                ];

                $cursor->addDay();
            }
        }

        ksort($buckets);

        $result = [];
        foreach ($buckets as $dateKey => $entries) {
            usort($entries, static function (array $a, array $b): int {
                $cmpTime = strcmp((string) $a['day_start_time'], (string) $b['day_start_time']);
                if ($cmpTime !== 0) {
                    return $cmpTime;
                }

                $cmpTs = ($a['_sort_start_ts'] <=> $b['_sort_start_ts']);
                if ($cmpTs !== 0) {
                    return $cmpTs;
                }

                return ((int) $a['booking']->id) <=> ((int) $b['booking']->id);
            });

            foreach ($entries as &$entry) {
                unset($entry['_sort_start_ts']);
            }
            unset($entry);

            $result[$dateKey] = collect($entries);
        }

        return collect($result);
    }

    /**
     * Sinkronkan record room_vehicle_bookings saat admin mengedit formulir tiket.
     * Harus dipanggil di dalam transaksi DB yang sama dengan penyimpanan tiket.
     *
     * @param  array<string, mixed>  $newFormData
     * @param  array<string, array{label: string, old: mixed, new: mixed}>  $changes
     * @return array{booking_id: int, asset_changed: bool, schedule_changed: bool}|null
     *
     * @throws ValidationException
     */
    public static function syncFromTicketEdit(
        Ticket $ticket,
        SubUnit $subUnit,
        array $newFormData,
        array $changes,
    ): ?array {
        $monitoredIds = self::monitoredFieldIds($subUnit);
        if (! $subUnit->is_monitored || $monitoredIds === []) {
            return null;
        }

        $changedKeys = array_map('strval', array_keys($changes));
        $changedMonitored = array_values(array_intersect($monitoredIds, $changedKeys));
        if ($changedMonitored === []) {
            return null;
        }

        $booking = $ticket->booking()->lockForUpdate()->first();
        if (! $booking) {
            return null;
        }

        if (in_array(strtolower((string) $booking->status), self::INACTIVE_BOOKING_STATUSES, true)) {
            throw ValidationException::withMessages([
                'form_data.'.$changedMonitored[0] => "Jadwal booking dengan status \"{$booking->status}\" tidak dapat diubah.",
            ]);
        }

        $assetFieldId = self::normalizeFieldId($subUnit->monitor_asset_field_id);
        $assetChanged = $assetFieldId !== null && in_array($assetFieldId, $changedKeys, true);
        $scheduleChanged = array_intersect(self::scheduleFieldIds($subUnit), $changedKeys) !== [];

        $newAssetName = self::resolveAssetName(
            $subUnit,
            $newFormData,
            (string) $booking->nama_aset,
            requireConfiguredField: $assetChanged,
        );

        if ($scheduleChanged) {
            $resolved = self::resolveScheduleFromFormData(
                $subUnit,
                $newFormData,
                $booking->tanggal_mulai ? Carbon::parse($booking->tanggal_mulai) : null,
                $booking->tanggal_selesai ? Carbon::parse($booking->tanggal_selesai) : null,
            );
            $newStartDT = $resolved['start'];
            $newEndDT = $resolved['end'];
        } else {
            // Hanya aset yang ditukar: pertahankan rentang waktu booking eksisting
            // agar booking yang sedang berjalan tidak tertolak aturan waktu lampau.
            $newStartDT = Carbon::parse($booking->tanggal_mulai);
            $newEndDT = Carbon::parse($booking->tanggal_selesai);
        }

        if (self::hasConflict($newAssetName, $newStartDT, $newEndDT, (int) $booking->id, lockForUpdate: true)) {
            $errorFieldId = $assetChanged && $assetFieldId !== null
                ? $assetFieldId
                : $changedMonitored[0];

            throw ValidationException::withMessages([
                'form_data.'.$errorFieldId => "Aset \"{$newAssetName}\" sudah dipesan pada jadwal tersebut.",
            ]);
        }

        $newTipe = filled($subUnit->monitor_kategori)
            ? trim((string) $subUnit->monitor_kategori)
            : (string) ($booking->tipe ?: 'Lainnya');

        $oldStart = $booking->tanggal_mulai ? Carbon::parse($booking->tanggal_mulai) : null;
        $oldEnd = $booking->tanggal_selesai ? Carbon::parse($booking->tanggal_selesai) : null;
        $actualAssetChanged = trim((string) $booking->nama_aset) !== $newAssetName;
        $actualScheduleChanged = ! $oldStart || ! $oldEnd
            || ! $oldStart->equalTo($newStartDT)
            || ! $oldEnd->equalTo($newEndDT);

        $booking->update([
            'tipe' => $newTipe,
            'nama_aset' => $newAssetName,
            'tanggal_mulai' => $newStartDT,
            'tanggal_selesai' => $newEndDT,
        ]);
        $ticket->setRelation('booking', $booking);

        return [
            'booking_id' => (int) $booking->id,
            'asset_changed' => $actualAssetChanged,
            'schedule_changed' => $actualScheduleChanged,
        ];
    }

    /**
     * Hapus cache notifikasi reminder jadwal booking agar reminder terkirim ulang untuk jadwal baru.
     */
    public static function forgetReminderCache(int $bookingId): void
    {
        foreach (['h10', 'started', 'h15_ending'] as $stageKey) {
            Cache::forget("booking_notif_{$stageKey}_{$bookingId}");
        }
    }

    /**
     * @param  array<int, mixed>  $rawIds
     * @return array<int, string>
     */
    private static function uniqueFieldIds(array $rawIds): array
    {
        $ids = [];
        foreach ($rawIds as $rawId) {
            $normalized = self::normalizeFieldId($rawId);
            if ($normalized !== null) {
                $ids[] = $normalized;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  iterable<int|string, FormField>|null  $formFields
     * @return Collection<int, FormField>
     */
    private static function resolveSubUnitFormFields(SubUnit $subUnit, ?iterable $formFields = null): Collection
    {
        if ($formFields !== null) {
            return collect($formFields)->filter(static fn ($f): bool => $f instanceof FormField)->values();
        }

        if ($subUnit->relationLoaded('formFields')) {
            return $subUnit->formFields;
        }

        if ($subUnit->exists) {
            return $subUnit->formFields()->orderBy('urutan')->orderBy('id')->get();
        }

        return collect();
    }

    private static function normalizeFieldId(mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $trimmed = trim((string) $id);

        return ($trimmed === '' || $trimmed === '0') ? null : $trimmed;
    }

    private static function isFilledScalar(mixed $value): bool
    {
        if (! is_scalar($value)) {
            return false;
        }

        return trim((string) $value) !== '';
    }

    /**
     * @param  array<string, mixed>  $formData
     *
     * @throws ValidationException
     */
    private static function resolveClockField(
        ?string $fieldId,
        array $formData,
        string $fallbackClock,
        string $requiredMessage,
        string $invalidMessage,
        DateTimeZone $tz,
    ): string {
        if ($fieldId === null) {
            return $fallbackClock;
        }

        $raw = $formData[$fieldId] ?? null;
        if (! self::isFilledScalar($raw)) {
            throw ValidationException::withMessages([
                'form_data.'.$fieldId => $requiredMessage,
            ]);
        }

        $clock = self::parseClockString((string) $raw, $tz);
        if ($clock === null) {
            throw ValidationException::withMessages([
                'form_data.'.$fieldId => $invalidMessage,
            ]);
        }

        return $clock;
    }

    private static function parseClockString(string $raw, DateTimeZone $tz): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            return null;
        }

        foreach (['H:i', 'H:i:s', 'G:i', 'G:i:s', 'Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $trimmed, $tz);
            if ($parsed && $parsed->format($format) === $trimmed) {
                return $parsed->format('H:i:s');
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $formData
     *
     * @throws ValidationException
     */
    private static function resolveDateTimeField(
        string $fieldId,
        array $formData,
        string $requiredMessage,
        string $invalidMessage,
        DateTimeZone $tz,
    ): Carbon {
        $raw = $formData[$fieldId] ?? null;
        if (! self::isFilledScalar($raw)) {
            throw ValidationException::withMessages([
                'form_data.'.$fieldId => $requiredMessage,
            ]);
        }

        $trimmed = trim((string) $raw);
        if (! str_contains($trimmed, "\0")) {
            foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s', 'd/m/Y H:i', 'd/m/Y H:i:s', 'd-m-Y H:i', 'd-m-Y H:i:s'] as $format) {
                $parsed = DateTimeImmutable::createFromFormat('!'.$format, $trimmed, $tz);
                if ($parsed && $parsed->format($format) === $trimmed) {
                    return Carbon::instance($parsed);
                }
            }

            if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})$/', $trimmed) === 1) {
                try {
                    return Carbon::parse($trimmed)->setTimezone($tz);
                } catch (\Throwable) {
                    // Ditangani oleh ValidationException di bawah.
                }
            }
        }

        throw ValidationException::withMessages([
            'form_data.'.$fieldId => $invalidMessage,
        ]);
    }
}
