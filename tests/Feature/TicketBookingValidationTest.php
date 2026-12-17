<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TicketBookingValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Unit $unit;
    private SubUnit $vehicleSubUnit;
    private FormField $assetField;
    private FormField $startDateField;
    private FormField $endDateField;
    private FormField $startTimeField;
    private FormField $endTimeField;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->unit = Unit::create([
            'nama_unit' => 'Sarpras',
            'deskripsi' => 'Unit Sarpras',
            'aktif' => true,
        ]);

        $this->vehicleSubUnit = SubUnit::create([
            'unit_id' => $this->unit->id,
            'nama_layanan' => 'Peminjaman Mobil',
            'deskripsi' => 'Peminjaman Kendaraan Dinas',
            'aktif' => true,
            'is_monitored' => true,
            'monitor_kategori' => 'Kendaraan',
        ]);

        $this->assetField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Kendaraan',
            'tipe_field' => 'dropdown',
            'opsi' => ['APV', 'Innova Silver'],
            'wajib' => true,
            'urutan' => 1,
        ]);
        $this->startDateField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Tanggal Pinjam',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'urutan' => 2,
        ]);
        $this->endDateField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Tanggal Kembali',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'urutan' => 3,
        ]);
        $this->startTimeField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Jam Mulai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 4,
        ]);
        $this->endTimeField = FormField::create([
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'label' => 'Jam Selesai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 5,
        ]);

        $this->vehicleSubUnit->update([
            'monitor_asset_field_id' => $this->assetField->id,
            'monitor_date_field_id' => $this->startDateField->id,
            'monitor_end_date_field_id' => $this->endDateField->id,
            'monitor_start_field_id' => $this->startTimeField->id,
            'monitor_end_field_id' => $this->endTimeField->id,
        ]);
    }

    public function test_api_rejects_past_date_booking(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10, 0, 0));
        Sanctum::actingAs($this->user, ['*']);

        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'form_data' => [
                (string) $this->assetField->id => 'APV',
                (string) $this->startDateField->id => '2026-11-10',
                (string) $this->endDateField->id => '2026-11-10',
                (string) $this->startTimeField->id => '09:00',
                (string) $this->endTimeField->id => '12:00',
            ],
        ])->assertStatus(422);

        $this->assertEquals(0, RoomVehicleBooking::count());
        Carbon::setTestNow();
    }

    public function test_api_rejects_end_time_before_start_time_on_same_day(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10, 0, 0));
        Sanctum::actingAs($this->user, ['*']);

        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'form_data' => [
                (string) $this->assetField->id => 'APV',
                (string) $this->startDateField->id => '2026-11-14',
                (string) $this->endDateField->id => '2026-11-14',
                (string) $this->startTimeField->id => '09:20',
                (string) $this->endTimeField->id => '09:01',
            ],
        ])->assertStatus(422);

        $this->assertEquals(0, RoomVehicleBooking::count());
        Carbon::setTestNow();
    }

    public function test_api_rejects_end_date_before_start_date(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10, 0, 0));
        Sanctum::actingAs($this->user, ['*']);

        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'form_data' => [
                (string) $this->assetField->id => 'APV',
                (string) $this->startDateField->id => '2026-11-14',
                (string) $this->endDateField->id => '2026-11-13',
                (string) $this->startTimeField->id => '09:00',
                (string) $this->endTimeField->id => '16:31',
            ],
        ])->assertStatus(422);

        $this->assertEquals(0, RoomVehicleBooking::count());
        Carbon::setTestNow();
    }

    public function test_api_allows_valid_multi_day_booking(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10, 0, 0));
        Sanctum::actingAs($this->user, ['*']);

        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'form_data' => [
                (string) $this->assetField->id => 'APV',
                (string) $this->startDateField->id => '2026-11-14',
                (string) $this->endDateField->id => '2026-11-15',
                (string) $this->startTimeField->id => '09:00',
                (string) $this->endTimeField->id => '08:00',
            ],
        ])->assertCreated();

        $this->assertEquals(1, RoomVehicleBooking::count());
        Carbon::setTestNow();
    }

    public function test_multi_day_room_booking_without_explicit_end_date_mapping_uses_fallback_and_blocks_middle_day_conflicts(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10, 0, 0, 'Asia/Jakarta'));

        $roomSubUnit = SubUnit::create([
            'unit_id' => $this->unit->id,
            'nama_layanan' => 'Penggunaan Ruangan',
            'deskripsi' => 'Layanan Ruangan Rapat',
            'aktif' => true,
            'is_monitored' => true,
            'monitor_kategori' => 'Ruangan',
        ]);

        $roomAsset = FormField::create([
            'sub_unit_id' => $roomSubUnit->id,
            'label' => 'Pilih Ruangan',
            'tipe_field' => 'dropdown',
            'opsi' => ['Aula Nurhayati', 'Ruang Rapat Pusat'],
            'wajib' => true,
            'urutan' => 1,
        ]);
        $roomStartDate = FormField::create([
            'sub_unit_id' => $roomSubUnit->id,
            'label' => 'Tanggal Pakai',
            'tipe_field' => 'tanggal',
            'wajib' => true,
            'urutan' => 2,
        ]);
        $roomEndDate = FormField::create([
            'sub_unit_id' => $roomSubUnit->id,
            'label' => 'Tanggal Selesai (Jika berhari-hari)',
            'tipe_field' => 'tanggal',
            'wajib' => false,
            'urutan' => 3,
        ]);
        $roomStartTime = FormField::create([
            'sub_unit_id' => $roomSubUnit->id,
            'label' => 'Jam Mulai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 4,
        ]);
        $roomEndTime = FormField::create([
            'sub_unit_id' => $roomSubUnit->id,
            'label' => 'Jam Selesai',
            'tipe_field' => 'waktu',
            'wajib' => true,
            'urutan' => 5,
        ]);

        // monitor_end_date_field_id sengaja dibiarkan null untuk menguji fallback
        $roomSubUnit->update([
            'monitor_asset_field_id' => $roomAsset->id,
            'monitor_date_field_id' => $roomStartDate->id,
            'monitor_end_date_field_id' => null,
            'monitor_start_field_id' => $roomStartTime->id,
            'monitor_end_field_id' => $roomEndTime->id,
        ]);

        // 1. Pengajuan berhari-hari via Web Wizard (jam selesai < jam mulai)
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $roomSubUnit->id,
                'form_data' => [
                    (string) $roomAsset->id => 'Aula Nurhayati',
                    (string) $roomStartDate->id => '2026-11-14',
                    (string) $roomEndDate->id => '2026-11-16',
                    (string) $roomStartTime->id => '09:00',
                    (string) $roomEndTime->id => '08:00',
                ],
            ])
            ->assertRedirect(route('tiket.riwayat'))
            ->assertSessionHasNoErrors();

        $bookingWeb = RoomVehicleBooking::firstOrFail();
        $this->assertSame('Aula Nurhayati', $bookingWeb->nama_aset);
        $this->assertSame('2026-11-14 09:00:00', $bookingWeb->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-16 08:00:00', $bookingWeb->tanggal_selesai->format('Y-m-d H:i:s'));

        // 2. Pengajuan berhari-hari via Mobile API
        Sanctum::actingAs($this->user, ['*']);
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $roomSubUnit->id,
            'form_data' => [
                (string) $roomAsset->id => 'Ruang Rapat Pusat',
                (string) $roomStartDate->id => '2026-11-17',
                (string) $roomEndDate->id => '2026-11-19',
                (string) $roomStartTime->id => '10:00',
                (string) $roomEndTime->id => '15:00',
            ],
        ])->assertCreated();

        $bookingApi = RoomVehicleBooking::where('nama_aset', 'Ruang Rapat Pusat')->firstOrFail();
        $this->assertSame('2026-11-17 10:00:00', $bookingApi->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-19 15:00:00', $bookingApi->tanggal_selesai->format('Y-m-d H:i:s'));

        // 3. Keduanya tampil di seluruh hari pada API /api/monitor/calendar
        $apiCalendar = collect($this->getJson('/api/monitor/calendar')->assertOk()->json('data'))->keyBy('date');
        foreach (['2026-11-14', '2026-11-15', '2026-11-16'] as $d) {
            $this->assertNotNull(collect($apiCalendar[$d]['bookings'] ?? [])->firstWhere('nama_aset', 'Aula Nurhayati'));
        }
        foreach (['2026-11-17', '2026-11-18', '2026-11-19'] as $d) {
            $this->assertNotNull(collect($apiCalendar[$d]['bookings'] ?? [])->firstWhere('nama_aset', 'Ruang Rapat Pusat'));
        }

        // 4. Pengajuan 1 hari yang menabrak hari tengah (15 Nov & 18 Nov) ditolak
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $roomSubUnit->id,
            'form_data' => [
                (string) $roomAsset->id => 'Ruang Rapat Pusat',
                (string) $roomStartDate->id => '2026-11-18',
                (string) $roomEndDate->id => '',
                (string) $roomStartTime->id => '11:00',
                (string) $roomEndTime->id => '13:00',
            ],
        ])->assertStatus(422);

        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $roomSubUnit->id,
                'form_data' => [
                    (string) $roomAsset->id => 'Aula Nurhayati',
                    (string) $roomStartDate->id => '2026-11-15',
                    (string) $roomEndDate->id => '',
                    (string) $roomStartTime->id => '10:00',
                    (string) $roomEndTime->id => '12:00',
                ],
            ])
            ->assertSessionHasErrors('form_data.'.$roomAsset->id);

        Carbon::setTestNow();
    }

    public function test_optional_empty_end_date_on_future_booking_stays_on_start_date_across_all_entrypoints(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 13, 10, 0, 0, 'Asia/Jakarta'));
        $this->endDateField->update(['wajib' => false]);

        Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'admin']);
        $admin = Admin::create([
            'username' => 'admin_booking_test',
            'email' => 'admin-booking@example.com',
            'name' => 'Admin Booking',
            'password' => Hash::make('password'),
        ]);
        $admin->assignRole('Admin');
        $admin->units()->attach($this->unit->id);

        // Web Wizard (20 Nov 09:00-11:00, endDate = '')
        $this->actingAs($this->user, 'web')
            ->post(route('tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->vehicleSubUnit->id,
                'form_data' => [
                    (string) $this->assetField->id => 'APV',
                    (string) $this->startDateField->id => '2026-11-20',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '11:00',
                ],
            ])
            ->assertRedirect(route('tiket.riwayat'))
            ->assertSessionHasNoErrors();

        // Mobile API (21 Nov 09:00-11:00, endDate = '')
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->user, ['*']);
        $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->vehicleSubUnit->id,
            'form_data' => [
                (string) $this->assetField->id => 'Innova Silver',
                (string) $this->startDateField->id => '2026-11-21',
                (string) $this->endDateField->id => '',
                (string) $this->startTimeField->id => '09:00',
                (string) $this->endTimeField->id => '11:00',
            ],
        ])->assertCreated();

        // Admin Create (22 Nov 09:00-11:00, endDate = '')
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')
            ->post(route('admin.tiket.store'), [
                'unit_id' => $this->unit->id,
                'sub_unit_id' => $this->vehicleSubUnit->id,
                'form_data' => [
                    (string) $this->assetField->id => 'APV',
                    (string) $this->startDateField->id => '2026-11-22',
                    (string) $this->endDateField->id => '',
                    (string) $this->startTimeField->id => '09:00',
                    (string) $this->endTimeField->id => '11:00',
                ],
            ])
            ->assertRedirect(route('admin.tiket.index'))
            ->assertSessionHasNoErrors();

        $bookings = RoomVehicleBooking::orderBy('id')->get();
        $this->assertCount(3, $bookings);
        $this->assertSame('2026-11-20 09:00:00', $bookings[0]->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-20 11:00:00', $bookings[0]->tanggal_selesai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-21 09:00:00', $bookings[1]->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-21 11:00:00', $bookings[1]->tanggal_selesai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-22 09:00:00', $bookings[2]->tanggal_mulai->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-22 11:00:00', $bookings[2]->tanggal_selesai->format('Y-m-d H:i:s'));

        Carbon::setTestNow();
    }
}
