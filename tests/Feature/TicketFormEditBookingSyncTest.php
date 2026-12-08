<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SlaConfig;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketEditHistory;
use App\Models\TicketLog;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TicketFormEditBookingSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Admin $admin;
    private Unit $unit;
    private SubUnit $vehicleSubUnit;
    private FormField $assetField;
    private FormField $destinationField;
    private FormField $startDateField;
    private FormField $endDateField;
    private FormField $startTimeField;
    private FormField $endTimeField;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        Notification::fake();

        $this->user = User::factory()->create(['name' => 'Pemohon Uji']);

        $this->unit = Unit::create([
            'nama_unit' => 'GA',
            'deskripsi' => 'General Affairs',
            'aktif' => true,
        ]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'admin']);

        $this->admin = Admin::create([
            'username' => 'admin_ga_test',
            'email' => 'admin-ga@example.com',
            'name' => 'Admin GA',
            'password' => Hash::make('password'),
        ]);
        $this->admin->assignRole('Admin');
        $this->admin->units()->attach($this->unit->id);

        $this->vehicleSubUnit = SubUnit::create([
            'unit_id' => $this->unit->id,
            'nama_layanan' => 'Penggunaan Kendaraan',
            'deskripsi' => 'Layanan Peminjaman Kendaraan',
            'aktif' => true,
            'is_monitored' => true,
            'monitor_kategori' => 'Kendaraan',
        ]);

        $this->assetField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Pilih Kendaraan',
            'tipe_field' => 'dropdown',
            'opsi' => ['Panther', 'APV', 'Innova Putih', 'Innova Silver'],
            'wajib' => true,
            'urutan' => 1,
        ]);

        $this->destinationField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Lokasi Tujuan',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 2,
        ]);

        $this->startDateField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Tanggal Peminjaman',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'urutan' => 3,
        ]);

        $this->endDateField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Tanggal Selesai (Jika berhari-hari)',
            'tipe_field' => 'tanggal',
            'wajib' => false,
            'urutan' => 4,
        ]);

        $this->startTimeField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Waktu Pengajuan',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 5,
        ]);

        $this->endTimeField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Waktu Pengembalian',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 6,
        ]);

        $this->vehicleSubUnit->update([
            'monitor_asset_field_id' => $this->assetField->id,
            'monitor_date_field_id' => $this->startDateField->id,
            'monitor_end_date_field_id' => $this->endDateField->id,
            'monitor_start_field_id' => $this->startTimeField->id,
            'monitor_end_field_id' => $this->endTimeField->id,
        ]);

        $cache = new \ReflectionProperty(SlaConfig::class, 'thresholdCache');
        $cache->setAccessible(true);
        $cache->setValue(null, []);

        SlaConfig::create([
            'sub_unit_id' => null,
            'priority' => 'Sedang',
            'jenis' => 'respon',
            'threshold_minutes' => 60,
        ]);
        SlaConfig::create([
            'sub_unit_id' => null,
            'priority' => 'Sedang',
            'jenis' => 'penyelesaian',
            'threshold_minutes' => 480,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function createVehicleTicket(
        string $asset,
        string $startDate = '2026-12-09',
        string $endDate = '',
        string $startTime = '09:00',
        string $endTime = '12:00',
        string $destination = 'Kantor Cabang',
        ?User $actor = null,
    ): Ticket {
        $actor ??= $this->user;
        $existingIds = Ticket::query()->pluck('id')->all();

        $this->actingAs($actor, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->vehicleSubUnit->id,
                'form_data' => [
                    (string) $this->assetField->id => $asset,
                    (string) $this->destinationField->id => $destination,
                    (string) $this->startDateField->id => $startDate,
                    (string) $this->endDateField->id => $endDate,
                    (string) $this->startTimeField->id => $startTime,
                    (string) $this->endTimeField->id => $endTime,
                ],
            ])
            ->assertRedirect(route('tiket.riwayat'))
            ->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();

        return Ticket::with('booking')->whereNotIn('id', $existingIds)->firstOrFail();
    }

    public function test_web_admin_edit_form_swapping_vehicle_updates_booking_live_monitor_calendar_and_conflict_checks(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicket('Innova Putih');
        $this->assertSame('Innova Putih', $ticket->booking->nama_aset);

        // Proses tiket agar status di Live Monitor menjadi "Dipesan"
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.status', $ticket), [
                'status' => 'on_proses',
                'catatan' => 'Disetujui admin',
            ])
            ->assertRedirect();

        // Admin mengubah kendaraan dari Innova Putih -> Innova Silver via Edit Formulir Tiket
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Silver',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '12:00',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Unit Innova Putih masuk servis, dialihkan ke Innova Silver',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $ticket->refresh();
        $booking = $ticket->booking()->firstOrFail();
        $this->assertSame('Innova Silver', $booking->nama_aset);
        $this->assertSame('2026-12-09 09:00:00', $booking->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-09 12:00:00', $booking->tanggal_selesai->format('Y-m-d H:i:s'));

        // Detail Tiket Admin menampilkan Innova Silver pada kartu booking & bookingSummary
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.tiket.show', $ticket))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ticket.booking.nama_aset', 'Innova Silver')
                ->where('bookingSummary.nama_aset', 'Innova Silver')
            );

        // Live Monitor Admin & Kalender (Jadwal Reservasi) langsung sinkron
        $adminMonitor = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.monitor.index'))
            ->assertOk();
        $adminAssets = collect($adminMonitor->original->getData()['page']['props']['assets']);
        $this->assertSame('Tersedia', $adminAssets->firstWhere('nama_aset', 'Innova Putih')['status']);
        $this->assertSame('Dipesan', $adminAssets->firstWhere('nama_aset', 'Innova Silver')['status']);

        $calendarBookings = collect($adminMonitor->original->getData()['page']['props']['calendarData'])
            ->flatMap(fn ($day) => $day['bookings']);
        $this->assertTrue($calendarBookings->contains(fn ($b) => $b['nama_aset'] === 'Innova Silver'));
        $this->assertFalse($calendarBookings->contains(fn ($b) => $b['nama_aset'] === 'Innova Putih'));

        // Live Monitor User juga sinkron
        $this->app['auth']->forgetGuards();
        $userMonitor = $this->actingAs($this->user, 'web')
            ->get(route('monitor'))
            ->assertOk();
        $userAssets = collect($userMonitor->original->getData()['page']['props']['assets']);
        $this->assertSame('Tersedia', $userAssets->firstWhere('nama_aset', 'Innova Putih')['status']);
        $this->assertSame('Dipesan', $userAssets->firstWhere('nama_aset', 'Innova Silver')['status']);

        // API Mobile Monitor & Calendar juga sinkron
        Sanctum::actingAs($this->user, ['*']);
        $apiAssets = collect($this->getJson('/api/monitor/assets')->assertOk()->json('data'));
        $this->assertSame('Tersedia', $apiAssets->firstWhere('nama_aset', 'Innova Putih')['status']);
        $this->assertSame('Dipesan', $apiAssets->firstWhere('nama_aset', 'Innova Silver')['status']);

        $apiCalendar = collect($this->getJson('/api/monitor/calendar')->assertOk()->json('data'))
            ->flatMap(fn ($day) => $day['bookings']);
        $this->assertTrue($apiCalendar->contains(fn ($b) => $b['nama_aset'] === 'Innova Silver'));
        $this->assertFalse($apiCalendar->contains(fn ($b) => $b['nama_aset'] === 'Innova Putih'));

        // Innova Putih sekarang dapat dipesan pemohon lain di jam yang sama
        $otherUser = User::factory()->create();
        $this->app['auth']->forgetGuards();
        $secondTicket = $this->createVehicleTicket('Innova Putih', '2026-12-09', '', '09:30', '11:30', 'Cabang 2', $otherUser);
        $this->assertSame('Innova Putih', $secondTicket->booking->nama_aset);

        // Sementara Innova Silver di jam yang sama ditolak karena bentrok
        $this->actingAs($otherUser, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->vehicleSubUnit->id,
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Silver',
                    (string) $this->destinationField->id => 'Cabang 3',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:30',
                    (string) $this->endTimeField->id => '11:30',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$this->assetField->id);
    }

    public function test_api_admin_edit_form_updates_booking_and_returns_fresh_booking_payload(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicket('Innova Putih');

        Sanctum::actingAs($this->admin, ['*']);
        $response = $this->patchJson("/api/tickets/{$ticket->id}/form", [
            'form_data' => [
                (string) $this->assetField->id => 'Innova Silver',
                (string) $this->destinationField->id => 'Kantor Cabang',
                (string) $this->startDateField->id => '2026-12-09',
                (string) $this->endDateField->id => '',
                (string) $this->startTimeField->id => '09:00',
                (string) $this->endTimeField->id => '12:00',
            ],
            'priority' => 'Sedang',
            'edit_reason' => 'Tukar ke Innova Silver via mobile admin',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.booking_nama_aset', 'Innova Silver');

        $this->assertSame('Innova Silver', $ticket->booking()->firstOrFail()->nama_aset);
    }

    public function test_edit_form_rejects_conflicting_vehicle_and_rolls_back_atomically(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $ticket1 = $this->createVehicleTicket('Innova Putih', '2026-12-09', '', '09:00', '12:00');
        $otherUser = User::factory()->create();
        $this->createVehicleTicket('Innova Silver', '2026-12-09', '', '10:00', '13:00', 'Bandara', $otherUser);

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket1), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Silver',
                    (string) $this->destinationField->id => 'Tujuan Baru',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '12:00',
                ],
                'priority' => 'Tinggi',
                'edit_reason' => 'Mencoba tukar ke kendaraan yang sudah terisi',
            ])
            ->assertSessionHasErrors('form_data.'.$this->assetField->id);

        $fresh = $ticket1->fresh('booking');
        $this->assertSame('Innova Putih', $fresh->form_data[(string) $this->assetField->id]);
        $this->assertSame('Kantor Cabang', $fresh->form_data[(string) $this->destinationField->id]);
        $this->assertNull($fresh->priority);
        $this->assertSame('Innova Putih', $fresh->booking->nama_aset);
        $this->assertSame(0, TicketEditHistory::where('ticket_id', $ticket1->id)->count());
        $this->assertSame(0, TicketLog::where('ticket_id', $ticket1->id)->where('aksi', 'edit_form')->count());
    }

    public function test_edit_form_allows_swapping_vehicle_for_ongoing_booking_and_updates_live_monitor(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicket('Innova Putih', '2026-12-09', '', '09:00', '12:00');
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.status', $ticket), [
                'status' => 'on_proses',
                'catatan' => 'Berangkat',
            ])
            ->assertRedirect();

        // Waktu sekarang sudah di tengah jadwal (10:30 WIB)
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 10, 30, 0, 'Asia/Jakarta'));

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Silver',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '12:00',
                ],
                'priority' => '',
                'edit_reason' => 'Ganti unit mendadak saat pemakaian berjalan',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('Innova Silver', $ticket->booking()->firstOrFail()->nama_aset);

        $monitor = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.monitor.index'))
            ->assertOk();
        $assets = collect($monitor->original->getData()['page']['props']['assets']);
        $this->assertSame('Tersedia', $assets->firstWhere('nama_aset', 'Innova Putih')['status']);
        $this->assertSame('Sedang Dipakai', $assets->firstWhere('nama_aset', 'Innova Silver')['status']);
    }

    public function test_edit_form_updates_schedule_on_same_vehicle_handles_multiday_and_clears_reminder_cache(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicket('Innova Putih', '2026-12-09', '', '09:00', '12:00');
        $booking = $ticket->booking()->firstOrFail();

        Cache::put("booking_notif_h10_{$booking->id}", true, now()->addHours(24));
        Cache::put("booking_notif_started_{$booking->id}", true, now()->addHours(24));
        Cache::put("booking_notif_h15_ending_{$booking->id}", true, now()->addHours(24));

        // 1. Perpanjang jam pada kendaraan yang sama (tidak bentrok dengan dirinya sendiri)
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Putih',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '14:00',
                ],
                'priority' => '',
                'edit_reason' => 'Perpanjang durasi penggunaan hingga jam 14:00',
            ])
            ->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame('2026-12-09 14:00:00', $booking->tanggal_selesai->format('Y-m-d H:i:s'));
        $this->assertFalse(Cache::has("booking_notif_h10_{$booking->id}"));
        $this->assertFalse(Cache::has("booking_notif_started_{$booking->id}"));
        $this->assertFalse(Cache::has("booking_notif_h15_ending_{$booking->id}"));

        // 2. Ubah ke pemakaian berhari-hari (multi-day)
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Putih',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '2026-12-10',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '11:00',
                ],
                'priority' => '',
                'edit_reason' => 'Dinas luar kota sampai besok',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-12-10 11:00:00', $booking->fresh()->tanggal_selesai->format('Y-m-d H:i:s'));

        // 3. Kosongkan lagi tanggal selesai -> kembali ke 1 hari (2026-12-09)
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Putih',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '14:00',
                ],
                'priority' => '',
                'edit_reason' => 'Kembali jadi 1 hari saja',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-12-09 14:00:00', $booking->fresh()->tanggal_selesai->format('Y-m-d H:i:s'));

        // 4. Tolak waktu selesai <= waktu mulai
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Putih',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '08:00',
                ],
                'priority' => '',
                'edit_reason' => 'Jam selesai salah',
            ])
            ->assertSessionHasErrors('form_data.'.$this->endTimeField->id);

        $this->assertSame('2026-12-09 14:00:00', $booking->fresh()->tanggal_selesai->format('Y-m-d H:i:s'));

        // 5. Tolak perpanjangan waktu yang menabrak booking lain pada aset yang sama
        $otherUser = User::factory()->create();
        $this->createVehicleTicket('Innova Putih', '2026-12-09', '', '15:00', '17:00', 'Pelabuhan', $otherUser);

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Putih',
                    (string) $this->destinationField->id => 'Kantor Cabang',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '16:00',
                ],
                'priority' => '',
                'edit_reason' => 'Perpanjang menabrak jadwal berikutnya',
            ])
            ->assertSessionHasErrors('form_data.'.$this->endTimeField->id);

        $this->assertSame('2026-12-09 14:00:00', $booking->fresh()->tanggal_selesai->format('Y-m-d H:i:s'));
    }

    public function test_edit_form_blocks_booking_changes_when_booking_is_finished_but_allows_non_booking_field_edits(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicket('Innova Putih');
        $ticket->update(['status' => 'on_proses']);
        $booking = $ticket->booking()->firstOrFail();
        $booking->update(['status' => 'selesai']);

        // Field non-booking tetap boleh diubah
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Putih',
                    (string) $this->destinationField->id => 'Lokasi Tujuan Diperbarui',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '12:00',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Lengkapi catatan tujuan setelah selesai',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Lokasi Tujuan Diperbarui', $ticket->fresh()->form_data[(string) $this->destinationField->id]);

        // Mengubah kendaraan saat booking sudah berstatus selesai harus ditolak
        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.tiket.form', $ticket), [
                'form_data' => [
                    (string) $this->assetField->id => 'Innova Silver',
                    (string) $this->destinationField->id => 'Lokasi Tujuan Diperbarui',
                    (string) $this->startDateField->id => '2026-12-09',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '12:00',
                ],
                'priority' => 'Sedang',
                'edit_reason' => 'Mencoba ubah kendaraan pada booking yang sudah selesai',
            ])
            ->assertSessionHasErrors('form_data.'.$this->assetField->id);

        $this->assertSame('Innova Putih', $ticket->fresh()->form_data[(string) $this->assetField->id]);
        $this->assertSame('selesai', $booking->fresh()->status);
        $this->assertSame('Innova Putih', $booking->fresh()->nama_aset);
    }

    public function test_sync_bookings_from_tickets_command_dry_run_and_execute(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 8, 0, 0, 'Asia/Jakarta'));

        // Tiket 1: form_data terlanjur diedit ke Innova Silver (13:00-15:00), booking masih Innova Putih (09:00-12:00)
        $ticket1 = $this->createVehicleTicket('Innova Putih', '2026-12-09', '', '09:00', '12:00');
        $ticket1->update([
            'form_data' => [
                (string) $this->assetField->id => 'Innova Silver',
                (string) $this->destinationField->id => 'Kantor Cabang',
                (string) $this->startDateField->id => '2026-12-09',
                (string) $this->endDateField->id => '',
                (string) $this->startTimeField->id => '13:00',
                (string) $this->endTimeField->id => '15:00',
            ],
        ]);

        // Tiket 2: form_data menunjuk ke APV, namun Tiket 3 sudah aktif memakai APV pada jam yang sama (bentrok)
        $ticket2 = $this->createVehicleTicket('Panther', '2026-12-09', '', '09:00', '12:00');
        $this->createVehicleTicket('APV', '2026-12-09', '', '10:00', '13:00');
        $ticket2->update([
            'form_data' => [
                (string) $this->assetField->id => 'APV',
                (string) $this->destinationField->id => 'Kantor Cabang',
                (string) $this->startDateField->id => '2026-12-09',
                (string) $this->endDateField->id => '',
                (string) $this->startTimeField->id => '09:00',
                (string) $this->endTimeField->id => '12:00',
            ],
        ]);

        // 1. Dry-run tidak mengubah database
        $this->artisan('booking:sync-from-tickets', ['--dry-run' => true])
            ->assertExitCode(0);

        $booking1 = $ticket1->booking()->firstOrFail();
        $booking2 = $ticket2->booking()->firstOrFail();
        $this->assertSame('Innova Putih', $booking1->nama_aset);
        $this->assertSame('Panther', $booking2->nama_aset);

        // 2. Eksekusi nyata menyinkronkan tiket 1 dan melewati tiket 2 karena bentrok
        $this->artisan('booking:sync-from-tickets')
            ->assertExitCode(0);

        $booking1->refresh();
        $booking2->refresh();
        $this->assertSame('Innova Silver', $booking1->nama_aset);
        $this->assertSame('2026-12-09 13:00:00', $booking1->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-09 15:00:00', $booking1->tanggal_selesai->format('Y-m-d H:i:s'));
        $this->assertSame('Panther', $booking2->nama_aset);
    }
}
