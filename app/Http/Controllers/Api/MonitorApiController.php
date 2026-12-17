<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\FormField;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class MonitorApiController extends Controller
{
    /**
     * Mengambil daftar aset beserta status ketersediaannya.
     * Dapat difilter berdasarkan tipe (misal: "Ruangan" atau "Kendaraan").
     */
    public function assets(Request $request)
    {
        $viewer = $request->user();
        $tipe = $request->query('tipe');
        $now = Carbon::now();
        $oneHourAgo = $now->copy()->subHour();
        $oneHourLater = $now->copy()->addHour();

        // 1. Ambil booking relevan (selesai dalam 1 jam terakhir atau di masa depan)
        $query = RoomVehicleBooking::whereNotIn('status', ['reject', 'dibatalkan', 'selesai'])
            ->whereHas('ticket', function ($tq) {
                $tq->whereNotIn('status', ['reject', 'dibatalkan']);
            })
            ->where('tanggal_selesai', '>=', $oneHourAgo)
            ->with([
                'ticket:id,user_id,created_by_admin_id,assigned_admin_id,unit_id,sub_unit_id,status',
                'ticket.user:id,username,name',
                'ticket.createdByAdmin:id,username,name',
            ]);

        if ($tipe) {
            $query->where('tipe', $tipe);
        }

        $bookings = $query->get();

        // 2. Kumpulkan aset terkonfigurasi dari SubUnit (Eager load FormField untuk eliminasi N+1)
        $monitoredSubUnits = SubUnit::where('is_monitored', true)->get();
        $fieldIds = $monitoredSubUnits->pluck('monitor_asset_field_id')->filter()->unique();
        $formFields = $fieldIds->isNotEmpty()
            ? FormField::whereIn('id', $fieldIds)->get()->keyBy('id')
            : collect();

        $configuredAssets = collect();

        foreach ($monitoredSubUnits as $su) {
            $hasOptions = false;
            if ($su->monitor_asset_field_id && isset($formFields[$su->monitor_asset_field_id])) {
                $field = $formFields[$su->monitor_asset_field_id];
                if (is_array($field->opsi)) {
                    foreach ($field->opsi as $opsiItem) {
                        $assetName = trim((string) (is_array($opsiItem) ? ($opsiItem['label'] ?? json_encode($opsiItem)) : $opsiItem));
                        if ($assetName === '') {
                            continue;
                        }
                        $configuredAssets->push((object)[
                            'nama_aset' => $assetName,
                            'tipe' => $su->monitor_kategori ?? 'Lainnya'
                        ]);
                    }
                    $hasOptions = true;
                }
            }
            if (!$hasOptions) {
                $configuredAssets->push((object)[
                    'nama_aset' => $su->nama_layanan,
                    'tipe' => $su->monitor_kategori ?? 'Lainnya'
                ]);
            }
        }

        // 3. Ambil aset dari historis booking (yang mungkin belum terkonfigurasi)
        $historicalAssetsQuery = RoomVehicleBooking::select('nama_aset', 'tipe')
            ->distinct()
            ->orderBy('tipe')
            ->orderBy('nama_aset');

        if ($tipe) {
            $historicalAssetsQuery->where('tipe', $tipe);
        }

        $historicalAssets = $historicalAssetsQuery->get();

        // 4. Gabungkan dan hilangkan duplikat
        $allAssets = $configuredAssets->merge($historicalAssets)->unique(function ($item) {
            return trim((string) $item->tipe) . '-' . trim((string) $item->nama_aset);
        })->values();

        if ($tipe) {
            $allAssets = $allAssets->where('tipe', $tipe)->values();
        }

        // 5. Fungsi format waktu
        $formatWaktu = function ($start, $end) {
            $s = Carbon::parse($start);
            $e = Carbon::parse($end);
            if ($s->isSameDay($e)) {
                return $s->format('d M Y, H:i') . ' - ' . $e->format('H:i');
            }
            return $s->format('d M, H:i') . ' - ' . $e->format('d M, H:i');
        };

        // 6. Mapping final: tentukan status per aset
        $result = $allAssets->map(function ($asset) use ($bookings, $now, $oneHourAgo, $oneHourLater, $formatWaktu, $viewer) {
            $targetAssetName = trim((string) $asset->nama_aset);
            $assetBookings = $bookings->filter(fn ($b) => trim((string) $b->nama_aset) === $targetAssetName);

            // 1. Cek apakah sedang aktif berlangsung saat ini (mulai <= now < selesai)
            $activeBooking = $assetBookings->filter(function ($b) use ($now) {
                return Carbon::parse($b->tanggal_mulai)->lte($now)
                    && Carbon::parse($b->tanggal_selesai)->gt($now);
            })->sortByDesc('tanggal_mulai')->first();

            if ($activeBooking) {
                $userStr = $activeBooking->ticket?->user?->name ?? $activeBooking->ticket?->createdByAdmin?->name ?? $activeBooking->ticket?->user?->username ?? $activeBooking->ticket?->createdByAdmin?->username ?? '-';
                $isApproved = in_array($activeBooking->status, ['on_proses', 'disetujui', 'solve'])
                    || in_array($activeBooking->ticket?->status, ['on_proses', 'solve']);
                $statusLabel = $isApproved ? 'Sedang Dipakai' : 'Menunggu Persetujuan';

                if ($activeBooking->ticket) {
                    $activeBooking->ticket->setRelation('booking', $activeBooking);
                }

                return [
                    'nama_aset' => $asset->nama_aset,
                    'tipe' => $asset->tipe,
                    'status' => $statusLabel,
                    'user' => $userStr,
                    'waktu' => $formatWaktu($activeBooking->tanggal_mulai, $activeBooking->tanggal_selesai),
                    'booking_id' => $activeBooking->id,
                    'ticket_id' => $activeBooking->ticket_id,
                    'can_finish_early' => ($viewer instanceof Admin || $viewer instanceof User)
                        && $activeBooking->ticket !== null
                        && BookingService::canFinishEarly($activeBooking->ticket, $viewer, $now),
                    'user_confirmation_status' => $activeBooking->user_confirmation_status,
                    'user_confirmation_label' => BookingService::confirmationLabel($activeBooking->user_confirmation_status),
                    'user_confirmation_note' => $activeBooking->user_confirmation_note,
                ];
            }

            // 2. Cek apakah ada booking berikutnya di masa depan (now < mulai)
            $upcomingBooking = $assetBookings->filter(function ($b) use ($now) {
                return Carbon::parse($b->tanggal_mulai)->gt($now);
            })->sortBy('tanggal_mulai')->first();

            if ($upcomingBooking) {
                $isApprovedUpcoming = in_array($upcomingBooking->status, ['on_proses', 'disetujui', 'solve'])
                    || in_array($upcomingBooking->ticket?->status, ['on_proses', 'solve']);
                $displayStatus = $isApprovedUpcoming ? 'Dipesan' : 'Menunggu Persetujuan';
                $userStr = $upcomingBooking->ticket?->user?->name ?? $upcomingBooking->ticket?->createdByAdmin?->name ?? $upcomingBooking->ticket?->user?->username ?? $upcomingBooking->ticket?->createdByAdmin?->username ?? '-';
                return [
                    'nama_aset' => $asset->nama_aset,
                    'tipe' => $asset->tipe,
                    'status' => $displayStatus,
                    'user' => $userStr,
                    'waktu' => $formatWaktu($upcomingBooking->tanggal_mulai, $upcomingBooking->tanggal_selesai),
                    'booking_id' => $upcomingBooking->id,
                    'ticket_id' => $upcomingBooking->ticket_id,
                    'user_confirmation_status' => $upcomingBooking->user_confirmation_status,
                    'user_confirmation_label' => BookingService::confirmationLabel($upcomingBooking->user_confirmation_status),
                    'user_confirmation_note' => $upcomingBooking->user_confirmation_note,
                ];
            }

            // 3. Cek apakah ada booking yang baru saja selesai dalam 1 jam terakhir (now - 1 jam <= selesai < now)
            $recentlyFinishedBooking = $assetBookings->filter(function ($b) use ($now, $oneHourAgo) {
                $end = Carbon::parse($b->tanggal_selesai);
                return $end->gte($oneHourAgo) && $end->lte($now);
            })->sortByDesc('tanggal_selesai')->first();

            if ($recentlyFinishedBooking) {
                $userStr = $recentlyFinishedBooking->ticket?->user?->name ?? $recentlyFinishedBooking->ticket?->createdByAdmin?->name ?? $recentlyFinishedBooking->ticket?->user?->username ?? $recentlyFinishedBooking->ticket?->createdByAdmin?->username ?? '-';
                return [
                    'nama_aset' => $asset->nama_aset,
                    'tipe' => $asset->tipe,
                    'status' => 'Selesai Digunakan',
                    'user' => $userStr,
                    'waktu' => $formatWaktu($recentlyFinishedBooking->tanggal_mulai, $recentlyFinishedBooking->tanggal_selesai),
                    'booking_id' => $recentlyFinishedBooking->id,
                ];
            }

            // 4. Tersedia
            return [
                'nama_aset' => $asset->nama_aset,
                'tipe' => $asset->tipe,
                'status' => 'Tersedia',
                'user' => null,
                'waktu' => null,
                'booking_id' => null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $result
        ]);
    }

    /**
     * Mengambil daftar booking mendatang (Kalender), diekspansi per tanggal aktif.
     */
    public function calendar(Request $request)
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($timezone);
        $days = min(max((int) $request->query('days', 30), 1), 365);
        $windowStart = $now->copy()->startOfDay();
        $windowEnd = $now->copy()->addDays($days)->endOfDay();

        $bookings = RoomVehicleBooking::whereNotIn('status', BookingService::INACTIVE_BOOKING_STATUSES)
            ->whereHas('ticket', function ($tq) {
                $tq->whereNotIn('status', ['reject', 'dibatalkan']);
            })
            ->where('tanggal_selesai', '>=', $windowStart)
            ->where('tanggal_mulai', '<=', $windowEnd)
            ->with(['ticket.user:id,username,name', 'ticket.createdByAdmin:id,username,name'])
            ->orderBy('tanggal_mulai', 'asc')
            ->get();

        $expanded = BookingService::expandBookingsByDate($bookings, $windowStart, $windowEnd, $timezone);

        $result = $expanded->map(function ($items, $date) {
            return [
                'date' => $date,
                'bookings' => $items->map(function (array $entry) {
                    /** @var RoomVehicleBooking $b */
                    $b = $entry['booking'];
                    $userStr = $b->ticket?->user?->name ?? $b->ticket?->createdByAdmin?->name ?? $b->ticket?->user?->username ?? $b->ticket?->createdByAdmin?->username ?? '-';

                    return [
                        'id' => $b->id,
                        'nama_aset' => $b->nama_aset,
                        'tipe' => $b->tipe,
                        'status' => $b->status,
                        'user' => $userStr,
                        'waktu' => $entry['rentang_lengkap'],
                        'waktu_hari_ini' => $entry['waktu_hari_ini'],
                        'day_start_time' => $entry['day_start_time'],
                        'day_end_time' => $entry['day_end_time'],
                        'is_multi_day' => $entry['is_multi_day'],
                        'day_index' => $entry['day_index'],
                        'total_days' => $entry['total_days'],
                        'is_full_day' => $entry['is_full_day'],
                        'waktu_raw' => [
                            'start' => $b->tanggal_mulai?->toIso8601String() ?? $b->tanggal_mulai,
                            'end' => $b->tanggal_selesai?->toIso8601String() ?? $b->tanggal_selesai,
                        ],
                    ];
                })->values(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }
}
