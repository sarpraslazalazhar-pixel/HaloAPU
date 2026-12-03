<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketLog;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserFacilityAndAdminLoanScopeTest extends TestCase
{
    use RefreshDatabase;

    private Unit $gaUnit;
    private Unit $itUnit;
    private SubUnit $loanSubUnit;
    private SubUnit $roomSubUnit;
    private SubUnit $vehicleSubUnit;
    private SubUnit $generalSubUnit;
    private FormField $alatField;
    private FormField $tglMulaiField;
    private FormField $tglSelesaiField;
    private Admin $gaOperator;
    private Admin $itOperator;
    private User $borrower;
    private User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Operator', 'Admin', 'Super Admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'admin']);
        }

        $this->gaUnit = Unit::create([
            'nama_unit' => 'GA',
            'deskripsi' => 'General Affairs',
            'aktif' => true,
        ]);

        $this->itUnit = Unit::create([
            'nama_unit' => 'IT',
            'deskripsi' => 'IT Support',
            'aktif' => true,
        ]);

        $this->loanSubUnit = SubUnit::create([
            'unit_id' => $this->gaUnit->id,
            'nama_layanan' => 'Peminjaman Alat',
            'aktif' => true,
            'wajib_kembali' => true,
        ]);

        $this->alatField = FormField::create([
            'sub_unit_id' => $this->loanSubUnit->id,
            'label' => 'Pilih Alat',
            'tipe_field' => 'multi_pilih',
            'wajib' => true,
            'opsi' => ['Infokus', 'Kabel HDMI'],
            'urutan' => 1,
        ]);

        $this->tglMulaiField = FormField::create([
            'sub_unit_id' => $this->loanSubUnit->id,
            'label' => 'Tanggal Mulai',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'opsi' => [],
            'urutan' => 2,
        ]);

        $this->tglSelesaiField = FormField::create([
            'sub_unit_id' => $this->loanSubUnit->id,
            'label' => 'Tanggal Selesai',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'opsi' => [],
            'urutan' => 3,
        ]);

        $this->roomSubUnit = SubUnit::create([
            'unit_id' => $this->gaUnit->id,
            'nama_layanan' => 'Peminjaman Ruangan',
            'aktif' => true,
            'is_monitored' => true,
            'monitor_kategori' => 'Ruangan',
        ]);
        $roomAssetField = FormField::create([
            'sub_unit_id' => $this->roomSubUnit->id,
            'label' => 'Pilih Ruangan',
            'tipe_field' => 'dropdown',
            'wajib' => true,
            'opsi' => ['Ruang Rapat A'],
            'urutan' => 1,
        ]);
        $this->roomSubUnit->update(['monitor_asset_field_id' => $roomAssetField->id]);

        $this->vehicleSubUnit = SubUnit::create([
            'unit_id' => $this->gaUnit->id,
            'nama_layanan' => 'Peminjaman Kendaraan',
            'aktif' => true,
            'is_monitored' => true,
            'monitor_kategori' => 'Kendaraan',
        ]);

        $this->generalSubUnit = SubUnit::create([
            'unit_id' => $this->itUnit->id,
            'nama_layanan' => 'Perbaikan Jaringan',
            'aktif' => true,
            'wajib_kembali' => false,
        ]);

        $this->gaOperator = Admin::factory()->create(['username' => 'ga_ops', 'name' => 'GA Operator']);
        $this->gaOperator->assignRole('Operator');
        $this->gaOperator->units()->attach($this->gaUnit->id);

        $this->itOperator = Admin::factory()->create(['username' => 'it_ops', 'name' => 'IT Operator']);
        $this->itOperator->assignRole('Operator');
        $this->itOperator->units()->attach($this->itUnit->id);

        $this->borrower = User::factory()->create(['name' => 'Sari Pengaju', 'username' => 'sari']);
        $this->otherUser = User::factory()->create(['name' => 'Dodi Lain', 'username' => 'dodi']);
    }

    public function test_user_facility_tab_shows_only_own_loan_and_monitor_tickets_on_web_and_api(): void
    {
        $now = Carbon::create(2026, 11, 30, 10, 0, 0);
        Carbon::setTestNow($now);

        // User's handed-over loan ticket (should show)
        $loanTicket = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->loanSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'web',
            'diserahkan_at' => $now->copy()->subHour(),
            'diserahkan_oleh_admin_id' => $this->gaOperator->id,
            'penerima_alat' => $this->borrower->name,
            'kondisi_serah' => 'baik',
            'form_data' => [
                (string) $this->alatField->id => ['Infokus'],
                (string) $this->tglMulaiField->id => $now->format('Y-m-d'),
                (string) $this->tglSelesaiField->id => $now->copy()->addDay()->format('Y-m-d'),
            ],
        ]);

        // User's active room booking (should show, can_finish_booking_early = true)
        $roomTicket = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $roomTicket->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat Utama',
            'tanggal_mulai' => $now->copy()->subMinutes(30),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        // User's active vehicle booking (should show, can_finish_booking_early = false)
        $vehicleTicket = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'mobile',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $vehicleTicket->id,
            'tipe' => 'Kendaraan',
            'nama_aset' => 'Avanza Hitam',
            'tanggal_mulai' => $now->copy()->subMinutes(30),
            'tanggal_selesai' => $now->copy()->addHours(3),
            'status' => 'on_proses',
        ]);

        // User's regular non-facility ticket (must NOT show in peminjaman_fasilitas tab)
        Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->itUnit->id,
            'sub_unit_id' => $this->generalSubUnit->id,
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);

        // Another user's room booking (must NOT show)
        $otherRoomTicket = Ticket::create([
            'user_id' => $this->otherUser->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $otherRoomTicket->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang VIP',
            'tanggal_mulai' => $now->copy()->subMinutes(15),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        // Web Inertia check
        $this->actingAs($this->borrower, 'web')
            ->get(route('tiket.riwayat', ['tab' => 'peminjaman_fasilitas']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Tiket/Riwayat')
                ->where('currentTab', 'peminjaman_fasilitas')
                ->where('tabCounts.semua', 4)
                ->where('tabCounts.peminjaman_fasilitas', 3)
                ->has('tickets.data', 3)
                ->where('tickets.data.0.id', $roomTicket->id)
                ->where('tickets.data.0.can_finish_booking_early', true)
                ->where('tickets.data.1.id', $loanTicket->id)
                ->where('tickets.data.1.can_lapor_kembali', true)
                ->where('tickets.data.2.id', $vehicleTicket->id)
                ->where('tickets.data.2.can_finish_booking_early', false)
            );

        // Filter facility_type=alat
        $this->actingAs($this->borrower, 'web')
            ->get(route('tiket.riwayat', ['tab' => 'peminjaman_fasilitas', 'facility_type' => 'alat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('tickets.data', 1)
                ->where('tickets.data.0.id', $loanTicket->id)
            );

        // Mobile API check
        Sanctum::actingAs($this->borrower, ['*']);
        $this->getJson('/api/tickets?tab=peminjaman_fasilitas')
            ->assertOk()
            ->assertJsonPath('meta.current_tab', 'peminjaman_fasilitas')
            ->assertJsonPath('meta.facility_active_count', 3)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $roomTicket->formatted_id)
            ->assertJsonPath('data.0.can_finish_booking_early', true)
            ->assertJsonPath('data.0.booking_nama_aset', 'Ruang Rapat Utama')
            ->assertJsonPath('data.1.id', $loanTicket->formatted_id)
            ->assertJsonPath('data.1.can_lapor_kembali', true)
            ->assertJsonPath('data.2.id', $vehicleTicket->formatted_id)
            ->assertJsonPath('data.2.can_finish_booking_early', false);

        Carbon::setTestNow();
    }

    public function test_user_can_finish_active_room_booking_early_and_immediately_frees_live_monitor(): void
    {
        $now = Carbon::create(2026, 11, 30, 10, 0, 0);
        Carbon::setTestNow($now);

        $roomTicket = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        $booking = RoomVehicleBooking::create([
            'ticket_id' => $roomTicket->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat A',
            'tanggal_mulai' => $now->copy()->subHour(),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        // Before finishing early, Live Monitor shows Sedang Dipakai
        $this->actingAs($this->borrower, 'web')
            ->get(route('monitor'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assets.0.nama_aset', 'Ruang Rapat A')
                ->where('assets.0.status', 'Sedang Dipakai')
            );

        // Web user finishes room early
        $this->actingAs($this->borrower, 'web')
            ->post(route('tiket.selesaikan-booking', $roomTicket->id), [
                'catatan' => 'Meeting sudah selesai lebih awal',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('selesai', $booking->fresh()->status);
        $this->assertSame('on_proses', $roomTicket->fresh()->status);

        $log = TicketLog::where('ticket_id', $roomTicket->id)
            ->where('aksi', 'booking_selesai_awal')
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Ruang Rapat A', $log->catatan);
        $this->assertStringContainsString('Meeting sudah selesai lebih awal', $log->catatan);

        // Live Monitor (Web User, Web Admin, Mobile API) immediately shows Tersedia
        $this->actingAs($this->borrower, 'web')
            ->get(route('monitor'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assets.0.nama_aset', 'Ruang Rapat A')
                ->where('assets.0.status', 'Tersedia')
            );

        $this->actingAs($this->gaOperator, 'admin')
            ->get(route('admin.monitor.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assets.0.nama_aset', 'Ruang Rapat A')
                ->where('assets.0.status', 'Tersedia')
            );

        Sanctum::actingAs($this->borrower, ['*']);
        $this->getJson('/api/monitor/assets?tipe=Ruangan')
            ->assertOk()
            ->assertJsonPath('data.0.nama_aset', 'Ruang Rapat A')
            ->assertJsonPath('data.0.status', 'Tersedia');

        // Overlap check no longer blocks the freed slot
        $hasConflict = RoomVehicleBooking::where('nama_aset', 'Ruang Rapat A')
            ->whereNotIn('status', ['reject', 'dibatalkan', 'selesai'])
            ->where('tanggal_mulai', '<', $now->copy()->addHours(2))
            ->where('tanggal_selesai', '>', $now)
            ->exists();
        $this->assertFalse($hasConflict);

        // Also test API finish-booking endpoint with a second room booking
        $roomTicket2 = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'mobile',
            'form_data' => [],
        ]);
        $booking2 = RoomVehicleBooking::create([
            'ticket_id' => $roomTicket2->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat B',
            'tanggal_mulai' => $now->copy()->subMinutes(15),
            'tanggal_selesai' => $now->copy()->addHour(),
            'status' => 'disetujui',
        ]);

        $this->postJson("/api/tickets/{$roomTicket2->id}/finish-booking", [
            'catatan' => 'Selesai via mobile',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking_status', 'selesai')
            ->assertJsonPath('data.can_finish_booking_early', false);

        $this->assertSame('selesai', $booking2->fresh()->status);

        Carbon::setTestNow();
    }

    public function test_finish_booking_early_guards_against_unauthorized_vehicle_unapproved_or_not_started(): void
    {
        $now = Carbon::create(2026, 11, 30, 10, 0, 0);
        Carbon::setTestNow($now);

        $activeRoom = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $activeRoom->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat C',
            'tanggal_mulai' => $now->copy()->subMinutes(10),
            'tanggal_selesai' => $now->copy()->addHour(),
            'status' => 'on_proses',
        ]);

        // Non-owner gets 403
        Sanctum::actingAs($this->otherUser, ['*']);
        $this->postJson("/api/tickets/{$activeRoom->id}/finish-booking")
            ->assertForbidden();

        // Vehicle booking gets 422
        $vehicleTicket = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $vehicleTicket->id,
            'tipe' => 'Kendaraan',
            'nama_aset' => 'Innova',
            'tanggal_mulai' => $now->copy()->subMinutes(10),
            'tanggal_selesai' => $now->copy()->addHour(),
            'status' => 'on_proses',
        ]);

        Sanctum::actingAs($this->borrower, ['*']);
        $this->postJson("/api/tickets/{$vehicleTicket->id}/finish-booking")
            ->assertStatus(422);

        // Unapproved (open) room booking gets 422
        $openRoom = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $openRoom->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat D',
            'tanggal_mulai' => $now->copy()->subMinutes(10),
            'tanggal_selesai' => $now->copy()->addHour(),
            'status' => 'open',
        ]);
        $this->postJson("/api/tickets/{$openRoom->id}/finish-booking")
            ->assertStatus(422);

        // Future (not yet started) room booking gets 422
        $futureRoom = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $futureRoom->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat E',
            'tanggal_mulai' => $now->copy()->addHours(2),
            'tanggal_selesai' => $now->copy()->addHours(4),
            'status' => 'on_proses',
        ]);
        $this->postJson("/api/tickets/{$futureRoom->id}/finish-booking")
            ->assertStatus(422);

        Carbon::setTestNow();
    }

    public function test_admin_ga_sees_all_loans_with_personal_return_marker_while_non_ga_sees_only_own_loans(): void
    {
        $now = Carbon::create(2026, 11, 30, 10, 0, 0);
        Carbon::setTestNow($now);

        // 1. User borrower's handed-over loan
        $userLoan = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->loanSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'web',
            'diserahkan_at' => $now->copy()->subHour(),
            'diserahkan_oleh_admin_id' => $this->gaOperator->id,
            'penerima_alat' => $this->borrower->name,
            'form_data' => [
                (string) $this->alatField->id => ['Infokus'],
                (string) $this->tglMulaiField->id => $now->format('Y-m-d'),
                (string) $this->tglSelesaiField->id => $now->copy()->addDay()->format('Y-m-d'),
            ],
        ]);

        // 2. GA Operator's OWN borrowed loan (handed over & not yet returned -> needs_my_return = true)
        $gaOwnLoan = Ticket::create([
            'user_id' => null,
            'created_by_admin_id' => $this->gaOperator->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->loanSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'web',
            'diserahkan_at' => $now->copy()->subMinutes(30),
            'diserahkan_oleh_admin_id' => $this->gaOperator->id,
            'penerima_alat' => $this->gaOperator->name,
            'form_data' => [
                (string) $this->alatField->id => ['Kabel HDMI'],
                (string) $this->tglMulaiField->id => $now->format('Y-m-d'),
                (string) $this->tglSelesaiField->id => $now->copy()->addDay()->format('Y-m-d'),
            ],
        ]);

        // 3. IT Operator's (non-GA) OWN borrowed loan (handed over -> IT operator can report return)
        $itOwnLoan = Ticket::create([
            'user_id' => null,
            'created_by_admin_id' => $this->itOperator->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->loanSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'mobile',
            'diserahkan_at' => $now->copy()->subMinutes(20),
            'diserahkan_oleh_admin_id' => $this->gaOperator->id,
            'penerima_alat' => $this->itOperator->name,
            'form_data' => [
                (string) $this->alatField->id => ['Infokus'],
                (string) $this->tglMulaiField->id => $now->format('Y-m-d'),
                (string) $this->tglSelesaiField->id => $now->copy()->addDay()->format('Y-m-d'),
            ],
        ]);

        // GA Admin sees ALL 3 loans + myPendingReturnCount = 1 + needs_my_return = true on gaOwnLoan
        $this->actingAs($this->gaOperator, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'peminjaman_alat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewEquipmentLoans', true)
                ->where('isEquipmentLoanManager', true)
                ->where('myPendingReturnCount', 1)
                ->where('tabCounts.peminjaman_alat', 3)
                ->has('tickets.data', 3)
            );

        Sanctum::actingAs($this->gaOperator, ['*']);
        $gaApi = $this->getJson('/api/tickets?tab=peminjaman_alat&loan_stage=aktif')
            ->assertOk()
            ->assertJsonPath('meta.is_equipment_loan_manager', true)
            ->assertJsonPath('meta.my_pending_return_count', 1)
            ->assertJsonCount(3, 'data');

        $gaItemsById = collect($gaApi->json('data'))->keyBy('id');
        $this->assertTrue($gaItemsById[$gaOwnLoan->formatted_id]['is_my_loan']);
        $this->assertTrue($gaItemsById[$gaOwnLoan->formatted_id]['needs_my_return']);
        $this->assertFalse($gaItemsById[$userLoan->formatted_id]['is_my_loan']);
        $this->assertFalse($gaItemsById[$userLoan->formatted_id]['needs_my_return']);
        $this->assertFalse($gaItemsById[$itOwnLoan->formatted_id]['is_my_loan']);

        // Non-GA IT Admin sees ONLY itOwnLoan (1 item), isEquipmentLoanManager = false, cannot manage handover, CAN report return
        $this->actingAs($this->itOperator, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'peminjaman_alat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewEquipmentLoans', true)
                ->where('isEquipmentLoanManager', false)
                ->where('currentTab', 'peminjaman_alat')
                ->where('tabCounts.peminjaman_alat', 1)
                ->has('tickets.data', 1)
                ->where('tickets.data.0.id', $itOwnLoan->id)
                ->where('tickets.data.0.is_my_loan', true)
                ->where('tickets.data.0.needs_my_return', true)
                ->where('tickets.data.0.can_serahkan', false)
                ->where('tickets.data.0.can_kembalikan', false)
                ->where('tickets.data.0.can_lapor_kembali', true)
            );

        Sanctum::actingAs($this->itOperator, ['*']);
        $this->getJson('/api/tickets?tab=peminjaman_alat&loan_stage=aktif')
            ->assertOk()
            ->assertJsonPath('meta.can_view_equipment_loans', true)
            ->assertJsonPath('meta.is_equipment_loan_manager', false)
            ->assertJsonPath('meta.my_pending_return_count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $itOwnLoan->formatted_id)
            ->assertJsonPath('data.0.is_my_loan', true)
            ->assertJsonPath('data.0.needs_my_return', true)
            ->assertJsonPath('data.0.can_lapor_kembali', true);

        // Non-GA IT Admin reports return for their own borrowed loan
        $this->postJson("/api/tickets/{$itOwnLoan->id}/lapor-kembali-alat", [
            'catatan_pengajuan_kembali' => 'Sudah ditaruh di ruang GA',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_peminjaman', 'Menunggu Konfirmasi Kembali');

        Carbon::setTestNow();
    }

    public function test_admin_with_access_can_finish_user_room_booking_early_while_unrelated_admin_cannot(): void
    {
        $now = Carbon::create(2026, 12, 2, 13, 30, 0);
        Carbon::setTestNow($now);

        $ticket1 = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        $booking1 = RoomVehicleBooking::create([
            'ticket_id' => $ticket1->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat F',
            'tanggal_mulai' => $now->copy()->subMinutes(15),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'disetujui',
        ]);

        // Unrelated IT Admin (not submitter, not assigned, outside GA unit) gets 403 & can_finish_early = false
        $this->actingAs($this->itOperator, 'admin')
            ->post(route('admin.tiket.selesaikan-booking', $ticket1))
            ->assertForbidden();

        Sanctum::actingAs($this->itOperator, ['*']);
        $this->postJson("/api/tickets/{$ticket1->id}/finish-booking")
            ->assertForbidden();

        $itAssets = $this->getJson('/api/monitor/assets?tipe=Ruangan')
            ->assertOk()
            ->json('data');
        $itRoomAsset = collect($itAssets)->firstWhere('nama_aset', 'Ruang Rapat F');
        $this->assertNotNull($itRoomAsset);
        $this->assertFalse($itRoomAsset['can_finish_early'] ?? true);

        // GA Admin (not submitter, has access via GA unit) sees canFinishBookingEarly = true on Detail, Index & Monitor
        $this->actingAs($this->gaOperator, 'admin')
            ->get(route('admin.tiket.show', $ticket1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canFinishBookingEarly', true)
                ->where('bookingSummary.can_finish_early', true)
            );

        $this->actingAs($this->gaOperator, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'masuk']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tickets.data.0.id', $ticket1->id)
                ->where('tickets.data.0.can_finish_booking_early', true)
            );

        Sanctum::actingAs($this->gaOperator, ['*']);
        $gaAssets = $this->getJson('/api/monitor/assets?tipe=Ruangan')
            ->assertOk()
            ->json('data');
        $gaRoomAsset = collect($gaAssets)->firstWhere('nama_aset', 'Ruang Rapat F');
        $this->assertNotNull($gaRoomAsset);
        $this->assertTrue($gaRoomAsset['can_finish_early'] ?? false);
        $this->assertSame($ticket1->id, $gaRoomAsset['ticket_id'] ?? null);

        // GA Admin finishes room booking via Web endpoint -> Live Monitor immediately becomes Tersedia
        $this->actingAs($this->gaOperator, 'admin')
            ->post(route('admin.tiket.selesaikan-booking', $ticket1), [
                'catatan' => 'Acara sudah selesai lebih cepat',
            ])
            ->assertRedirect();

        $booking1->refresh();
        $this->assertSame('selesai', $booking1->status);

        $afterAssets = $this->actingAs($this->gaOperator, 'admin')
            ->getJson('/api/monitor/assets?tipe=Ruangan')
            ->assertOk()
            ->json('data');
        $afterRoom = collect($afterAssets)->firstWhere('nama_aset', 'Ruang Rapat F');
        $this->assertSame('Tersedia', $afterRoom['status'] ?? null);

        // Second room booking: GA Admin can also finish via Mobile/API endpoint
        $ticket2 = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'mobile',
            'form_data' => [],
        ]);
        $booking2 = RoomVehicleBooking::create([
            'ticket_id' => $ticket2->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat A',
            'tanggal_mulai' => $now->copy()->subMinutes(20),
            'tanggal_selesai' => $now->copy()->addHours(1),
            'status' => 'disetujui',
        ]);

        Sanctum::actingAs($this->gaOperator, ['*']);
        $this->postJson("/api/tickets/{$ticket2->id}/finish-booking", [
            'catatan' => 'Ruangan siap digunakan kembali',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.booking_status', 'selesai')
            ->assertJsonPath('data.can_finish_booking_early', false);

        $booking2->refresh();
        $this->assertSame('selesai', $booking2->status);

        Carbon::setTestNow();
    }

    public function test_non_ga_unassigned_admin_gets_personal_facility_tab_with_submitted_room_bookings_while_assigned_admin_keeps_loan_tab(): void
    {
        $now = Carbon::create(2026, 12, 3, 10, 0, 0);
        Carbon::setTestNow($now);

        // Non-GA IT admin submits their own active room booking (Live Monitor) and equipment loan
        $itSubmittedRoom = Ticket::create([
            'user_id' => null,
            'created_by_admin_id' => $this->itOperator->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'mobile',
            'form_data' => [],
        ]);
        $itRoomBooking = RoomVehicleBooking::create([
            'ticket_id' => $itSubmittedRoom->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Rapat VIP',
            'tanggal_mulai' => $now->copy()->subMinutes(15),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        $itSubmittedLoan = Ticket::create([
            'user_id' => null,
            'created_by_admin_id' => $this->itOperator->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->loanSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'web',
            'diserahkan_at' => $now->copy()->subMinutes(20),
            'diserahkan_oleh_admin_id' => $this->gaOperator->id,
            'penerima_alat' => $this->itOperator->name,
            'form_data' => [
                (string) $this->alatField->id => ['Infokus'],
                (string) $this->tglMulaiField->id => $now->format('Y-m-d'),
                (string) $this->tglSelesaiField->id => $now->copy()->addDay()->format('Y-m-d'),
            ],
        ]);

        // Unrelated user room booking must NOT appear in IT admin's personal facility tab
        $otherRoom = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'assigned_admin_id' => $this->gaOperator->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $otherRoom->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Lain',
            'tanggal_mulai' => $now->copy()->subMinutes(10),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        // Web Admin: non-GA unassigned IT admin sees isPersonalFacilityTab = true and BOTH loan + submitted room booking
        $this->actingAs($this->itOperator, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'peminjaman_alat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isEquipmentLoanManager', false)
                ->where('isPersonalFacilityTab', true)
                ->where('tabCounts.peminjaman_alat', 2)
                ->where('loanStageCounts.aktif', 2)
                ->has('tickets.data', 2)
                ->where('tickets.data.0.id', $itSubmittedRoom->id)
                ->where('tickets.data.0.is_equipment_loan', false)
                ->where('tickets.data.0.can_finish_booking_early', true)
                ->where('tickets.data.0.booking_summary.nama_aset', 'Ruang Rapat VIP')
                ->where('tickets.data.1.id', $itSubmittedLoan->id)
                ->where('tickets.data.1.is_equipment_loan', true)
            );

        // Mobile API: non-GA unassigned IT admin gets is_personal_facility_tab = true, loan_tab_label = 'Pinjam & Fasilitas'
        Sanctum::actingAs($this->itOperator, ['*']);
        $this->getJson('/api/tickets?tab=peminjaman_alat&loan_stage=aktif')
            ->assertOk()
            ->assertJsonPath('meta.is_personal_facility_tab', true)
            ->assertJsonPath('meta.loan_tab_label', 'Pinjam & Fasilitas')
            ->assertJsonPath('meta.peminjaman_alat_count', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $itSubmittedRoom->formatted_id)
            ->assertJsonPath('data.0.is_equipment_loan', false)
            ->assertJsonPath('data.0.has_booking', true)
            ->assertJsonPath('data.0.can_finish_booking_early', true)
            ->assertJsonPath('data.1.id', $itSubmittedLoan->formatted_id)
            ->assertJsonPath('data.1.is_equipment_loan', true);

        // Finish the room booking early -> moves from 'aktif' to 'dikembalikan' (Selesai / Kembali)
        $this->postJson("/api/tickets/{$itSubmittedRoom->id}/finish-booking")
            ->assertOk();
        $this->assertSame('selesai', $itRoomBooking->fresh()->status);

        $this->getJson('/api/tickets?tab=peminjaman_alat&loan_stage=aktif')
            ->assertOk()
            ->assertJsonPath('meta.peminjaman_alat_count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $itSubmittedLoan->formatted_id);

        $this->getJson('/api/tickets?tab=peminjaman_alat&loan_stage=dikembalikan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $itSubmittedRoom->formatted_id);

        // GA Admin still keeps isPersonalFacilityTab = false and sees equipment loans in peminjaman_alat tab
        $this->actingAs($this->gaOperator, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'peminjaman_alat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isEquipmentLoanManager', true)
                ->where('isPersonalFacilityTab', false)
                ->where('tabCounts.peminjaman_alat', 1)
                ->has('tickets.data', 1)
                ->where('tickets.data.0.id', $itSubmittedLoan->id)
            );

        // Non-GA Admin who IS assigned to a Live Monitor booking or Peminjaman Alat switches off personal mode
        $otherAdmin = Admin::factory()->create(['username' => 'ops_assigned', 'name' => 'Assigned Non-GA']);
        $otherAdmin->assignRole('Operator');
        $otherAdmin->units()->attach($this->itUnit->id);

        $assignedRoom = Ticket::create([
            'user_id' => $this->borrower->id,
            'unit_id' => $this->gaUnit->id,
            'sub_unit_id' => $this->roomSubUnit->id,
            'assigned_admin_id' => $otherAdmin->id,
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'web',
            'form_data' => [],
        ]);
        RoomVehicleBooking::create([
            'ticket_id' => $assignedRoom->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Ruang Ditugaskan',
            'tanggal_mulai' => $now->copy()->subMinutes(10),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        Sanctum::actingAs($otherAdmin, ['*']);
        $this->getJson('/api/tickets?tab=peminjaman_alat')
            ->assertOk()
            ->assertJsonPath('meta.is_personal_facility_tab', false)
            ->assertJsonPath('meta.loan_tab_label', 'Peminjaman Alat')
            ->assertJsonCount(0, 'data');

        Carbon::setTestNow();
    }
}
