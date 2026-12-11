<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SlaConfig;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketLog;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\BookingUserConfirmationNotification;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BookingUserConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private User $otherUser;
    private Unit $gaUnit;
    private Unit $itUnit;
    private Admin $gaAdmin;
    private Admin $operator;
    private Admin $superAdmin;
    private Admin $itAdmin;
    private SubUnit $vehicleSubUnit;
    private FormField $assetField;
    private FormField $startDateField;
    private FormField $startTimeField;
    private FormField $endTimeField;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        Notification::fake();

        $this->user = User::factory()->create(['name' => 'Pemohon Uji']);
        $this->otherUser = User::factory()->create(['name' => 'User Lain']);

        $this->gaUnit = Unit::create([
            'nama_unit' => 'GA',
            'deskripsi' => 'General Affairs',
            'aktif' => true,
        ]);

        $this->itUnit = Unit::create([
            'nama_unit' => 'IT',
            'deskripsi' => 'Information Technology',
            'aktif' => true,
        ]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);

        $this->gaAdmin = Admin::create([
            'username' => 'admin_ga_confirm',
            'email' => 'admin-ga-confirm@example.com',
            'name' => 'Admin GA',
            'password' => Hash::make('password'),
        ]);
        $this->gaAdmin->assignRole('Admin');
        $this->gaAdmin->units()->attach($this->gaUnit->id);

        $this->operator = Admin::create([
            'username' => 'operator_ga_confirm',
            'email' => 'operator-ga-confirm@example.com',
            'name' => 'Petugas GA',
            'password' => Hash::make('password'),
        ]);
        $this->operator->assignRole('Operator');
        $this->operator->units()->attach($this->gaUnit->id);

        $this->superAdmin = Admin::create([
            'username' => 'superadmin_confirm',
            'email' => 'superadmin-confirm@example.com',
            'name' => 'Super Admin',
            'password' => Hash::make('password'),
        ]);
        $this->superAdmin->assignRole('Super Admin');

        $this->itAdmin = Admin::create([
            'username' => 'admin_it_unrelated',
            'email' => 'admin-it-unrelated@example.com',
            'name' => 'Admin IT',
            'password' => Hash::make('password'),
        ]);
        $this->itAdmin->assignRole('Admin');
        $this->itAdmin->units()->attach($this->itUnit->id);

        $this->vehicleSubUnit = SubUnit::create([
            'unit_id' => $this->gaUnit->id,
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
            'opsi' => ['Innova Silver', 'Avanza Hitam'],
            'wajib' => true,
            'urutan' => 1,
        ]);

        $this->startDateField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Tanggal Pemakaian',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'urutan' => 2,
        ]);

        $this->startTimeField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Jam Mulai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 3,
        ]);

        $this->endTimeField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Jam Selesai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 4,
        ]);

        $this->vehicleSubUnit->update([
            'monitor_asset_field_id' => $this->assetField->id,
            'monitor_date_field_id' => $this->startDateField->id,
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

    private function createVehicleTicketForUser(
        ?User $actor = null,
        string $asset = 'Innova Silver',
        string $date = '2026-12-11',
        string $startTime = '09:00',
        string $endTime = '12:00',
    ): Ticket {
        $actor ??= $this->user;
        $existingIds = Ticket::query()->pluck('id')->all();

        $this->actingAs($actor, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->gaUnit->id,
                'sub_unit_id' => $this->vehicleSubUnit->id,
                'form_data' => [
                    (string) $this->assetField->id => $asset,
                    (string) $this->startDateField->id => $date,
                    (string) $this->startTimeField->id => $startTime,
                    (string) $this->endTimeField->id => $endTime,
                ],
            ])
            ->assertRedirect(route('tiket.riwayat'))
            ->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();

        return Ticket::with('booking')->whereNotIn('id', $existingIds)->firstOrFail();
    }

    public function test_user_can_confirm_usage_without_changing_ticket_status_and_notifies_only_ga_and_superadmin(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 30, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicketForUser();

        $this->actingAs($this->gaAdmin, 'admin')
            ->patch(route('admin.tiket.status', $ticket), [
                'status' => 'on_proses',
                'catatan' => 'Kendaraan disetujui',
            ])
            ->assertRedirect();

        $ticket->update(['assigned_admin_id' => $this->operator->id]);
        $this->app['auth']->forgetGuards();
        Notification::fake();

        $ticket->refresh();
        $bookingStatusBefore = $ticket->booking()->firstOrFail()->status;
        $ticketStatusBefore = $ticket->status;

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.konfirmasi-booking', $ticket), [
                'confirmation_type' => BookingService::USER_CONFIRM_USE,
                'catatan' => 'Kendaraan sudah diambil sesuai jadwal',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $ticket->refresh();
        $booking = $ticket->booking()->firstOrFail();

        $this->assertSame($ticketStatusBefore, $ticket->status);
        $this->assertSame($bookingStatusBefore, $booking->status);
        $this->assertSame('disetujui', $booking->status);
        $this->assertSame(BookingService::USER_CONFIRM_USE, $booking->user_confirmation_status);
        $this->assertSame('Kendaraan sudah diambil sesuai jadwal', $booking->user_confirmation_note);
        $this->assertSame('Pemohon Uji', $booking->user_confirmed_by_name);
        $this->assertNotNull($booking->user_confirmed_at);

        $this->assertDatabaseHas('ticket_logs', [
            'ticket_id' => $ticket->id,
            'aksi' => 'booking_confirm_use',
        ]);

        Notification::assertSentTo($this->gaAdmin, BookingUserConfirmationNotification::class);
        Notification::assertSentTo($this->operator, BookingUserConfirmationNotification::class);
        Notification::assertSentTo($this->superAdmin, BookingUserConfirmationNotification::class);
        Notification::assertNotSentTo($this->itAdmin, BookingUserConfirmationNotification::class);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->gaAdmin, 'admin')
            ->get(route('admin.tiket.show', $ticket))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bookingSummary.user_confirmation_status', BookingService::USER_CONFIRM_USE)
                ->where('bookingSummary.user_confirmation_label', 'Terkonfirmasi Dipakai')
                ->where('bookingSummary.user_confirmation_note', 'Kendaraan sudah diambil sesuai jadwal')
                ->where('bookingSummary.can_confirm_use', false)
                ->where('bookingSummary.can_confirm_cancel', false)
            );
    }

    public function test_user_can_send_cancellation_info_without_auto_cancelling_ticket_or_booking(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicketForUser();
        Notification::fake();

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.konfirmasi-booking', $ticket), [
                'confirmation_type' => BookingService::USER_CONFIRM_CANCEL,
                'catatan' => 'Agenda rapat dimajukan ke besok',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $ticket->refresh();
        $booking = $ticket->booking()->firstOrFail();

        $this->assertSame('open', $ticket->status);
        $this->assertSame('open', $booking->status);
        $this->assertSame(BookingService::USER_CONFIRM_CANCEL, $booking->user_confirmation_status);
        $this->assertSame('Agenda rapat dimajukan ke besok', $booking->user_confirmation_note);

        $log = TicketLog::where('ticket_id', $ticket->id)
            ->where('aksi', 'booking_confirm_cancel')
            ->first();
        $this->assertNotNull($log);

        Notification::assertSentTo($this->gaAdmin, BookingUserConfirmationNotification::class);
        Notification::assertSentTo($this->superAdmin, BookingUserConfirmationNotification::class);
        Notification::assertNotSentTo($this->itAdmin, BookingUserConfirmationNotification::class);
    }

    public function test_requester_cannot_confirm_usage_before_booking_is_approved(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicketForUser();

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.konfirmasi-booking', $ticket), [
                'confirmation_type' => BookingService::USER_CONFIRM_USE,
                'catatan' => 'Ingin pakai lebih cepat',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($ticket->booking()->firstOrFail()->user_confirmation_status);
    }

    public function test_admin_requester_can_confirm_booking_and_is_excluded_from_self_notification(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 0, 0, 'Asia/Jakarta'));

        $existingIds = Ticket::query()->pluck('id')->all();

        $this->actingAs($this->gaAdmin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->gaUnit->id,
                'sub_unit_id' => $this->vehicleSubUnit->id,
                'form_data' => [
                    (string) $this->assetField->id => 'Avanza Hitam',
                    (string) $this->startDateField->id => '2026-12-11',
                    (string) $this->startTimeField->id => '10:00',
                    (string) $this->endTimeField->id => '13:00',
                ],
            ])
            ->assertRedirect();

        $ticket = Ticket::with('booking')->whereNotIn('id', $existingIds)->firstOrFail();

        $this->actingAs($this->gaAdmin, 'admin')
            ->patch(route('admin.tiket.status', $ticket), [
                'status' => 'on_proses',
                'catatan' => 'Siap digunakan',
            ])
            ->assertRedirect();

        Notification::fake();

        $this->actingAs($this->gaAdmin, 'admin')
            ->post(route('admin.tiket.konfirmasi-booking', $ticket), [
                'confirmation_type' => BookingService::USER_CONFIRM_USE,
                'catatan' => 'Kunci mobil sudah diambil',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $booking = $ticket->booking()->firstOrFail();
        $this->assertSame(BookingService::USER_CONFIRM_USE, $booking->user_confirmation_status);

        Notification::assertNotSentTo($this->gaAdmin, BookingUserConfirmationNotification::class);
        Notification::assertSentTo($this->operator, BookingUserConfirmationNotification::class);
        Notification::assertSentTo($this->superAdmin, BookingUserConfirmationNotification::class);
        Notification::assertNotSentTo($this->itAdmin, BookingUserConfirmationNotification::class);
    }

    public function test_non_requester_user_cannot_confirm_someone_elses_booking(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicketForUser();

        $this->actingAs($this->otherUser, 'web')
            ->post(route('tiket.konfirmasi-booking', $ticket), [
                'confirmation_type' => BookingService::USER_CONFIRM_CANCEL,
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->otherUser);

        $this->postJson("/api/tickets/{$ticket->id}/confirm-booking", [
            'confirmation_type' => BookingService::USER_CONFIRM_CANCEL,
        ])->assertForbidden();
    }

    public function test_equipment_loan_ticket_cannot_use_booking_confirmation(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 0, 0, 'Asia/Jakarta'));

        $loanSubUnit = SubUnit::create([
            'unit_id' => $this->gaUnit->id,
            'nama_layanan' => 'Peminjaman Alat',
            'deskripsi' => 'Peminjaman Proyektor',
            'aktif' => true,
            'is_monitored' => true,
            'wajib_kembali' => true,
            'monitor_kategori' => 'Peralatan',
        ]);

        $ticket = Ticket::create([
            'user_id' => $this->user->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $loanSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'form_data' => ['keperluan' => 'Presentasi'],
        ]);

        RoomVehicleBooking::create([
            'ticket_id' => $ticket->id,
            'tipe' => 'Peralatan',
            'nama_aset' => 'Proyektor Epson',
            'tanggal_mulai' => Carbon::create(2026, 12, 11, 9, 0, 0, 'Asia/Jakarta'),
            'tanggal_selesai' => Carbon::create(2026, 12, 11, 12, 0, 0, 'Asia/Jakarta'),
            'status' => 'on_proses',
        ]);

        $summary = BookingService::extractBookingSummary($ticket->fresh(['booking', 'subUnit']), $this->user);
        $this->assertFalse($summary['can_confirm_use']);
        $this->assertFalse($summary['can_confirm_cancel']);

        Sanctum::actingAs($this->user);
        $this->postJson("/api/tickets/{$ticket->id}/confirm-booking", [
            'confirmation_type' => BookingService::USER_CONFIRM_CANCEL,
        ])->assertStatus(422);
    }

    public function test_api_confirm_booking_and_live_monitor_expose_confirmation_badges(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 11, 8, 0, 0, 'Asia/Jakarta'));

        $ticket = $this->createVehicleTicketForUser();

        $this->actingAs($this->gaAdmin, 'admin')
            ->patch(route('admin.tiket.status', $ticket), [
                'status' => 'on_proses',
                'catatan' => 'Disetujui',
            ])
            ->assertRedirect();

        Carbon::setTestNow(Carbon::create(2026, 12, 11, 9, 30, 0, 'Asia/Jakarta'));
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->user);

        $this->postJson("/api/tickets/{$ticket->id}/confirm-booking", [
            'confirmation_type' => BookingService::USER_CONFIRM_CANCEL,
            'catatan' => 'Agenda keluar kota dibatalkan',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking_user_confirmation_status', BookingService::USER_CONFIRM_CANCEL)
            ->assertJsonPath('data.booking_user_confirmation_label', 'Info Batal dari User')
            ->assertJsonPath('data.booking_user_confirmation_note', 'Agenda keluar kota dibatalkan')
            ->assertJsonPath('data.status', 'on_proses')
            ->assertJsonPath('data.booking_status', 'disetujui');

        $monitorRes = $this->getJson('/api/monitor/assets')
            ->assertOk()
            ->assertJsonPath('success', true);

        $asset = collect($monitorRes->json('data'))->firstWhere('nama_aset', 'Innova Silver');
        $this->assertNotNull($asset);
        $this->assertSame(BookingService::USER_CONFIRM_CANCEL, $asset['user_confirmation_status']);
        $this->assertSame('Info Batal dari User', $asset['user_confirmation_label']);
        $this->assertSame('Agenda keluar kota dibatalkan', $asset['user_confirmation_note']);
    }
}
