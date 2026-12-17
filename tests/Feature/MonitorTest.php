<?php

namespace Tests\Feature;

use App\Models\RoomVehicleBooking;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MonitorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Unit $unit;
    private SubUnit $subUnit;
    private Ticket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->unit = Unit::create([
            'nama_unit' => 'IT Support',
            'deskripsi' => 'Unit IT Support',
            'aktif' => true,
        ]);

        $this->subUnit = SubUnit::create([
            'unit_id' => $this->unit->id,
            'nama_layanan' => 'Jaringan dan Internet',
            'deskripsi' => 'Jaringan dan Internet',
            'aktif' => true,
        ]);

        $this->ticket = Ticket::create([
            'user_id' => $this->user->id,
            'unit_id' => $this->unit->id,
            'sub_unit_id' => $this->subUnit->id,
            'form_data' => [],
            'status' => 'open',
        ]);
    }

    /**
     * Logic for status determination (Tersedia, Dipesan, Sedang Dipakai, Selesai Digunakan, Menunggu Persetujuan) works correctly.
     */
    public function test_asset_status_determination_works_correctly(): void
    {
        // 1. Initially, with no bookings, check assets are empty
        $response = $this->actingAs($this->user)->get('/monitor');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('User/Monitor/Index')
            ->has('assets', 0)
        );

        // Set a base fixed time for testing
        $now = Carbon::create(2026, 7, 13, 12, 0, 0);
        Carbon::setTestNow($now);

        // 2. Create an asset with a booking that ended 3 hours ago (> 1 hour buffer). It should show as 'Tersedia'
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'ruang',
            'nama_aset' => 'Ruang Meeting A',
            'tanggal_mulai' => $now->copy()->subHours(5),
            'tanggal_selesai' => $now->copy()->subHours(3),
            'status' => 'on_proses',
        ]);

        $response = $this->actingAs($this->user)->get('/monitor');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('User/Monitor/Index')
            ->has('assets', 1, fn (Assert $asset) => $asset
                ->where('nama_aset', 'Ruang Meeting A')
                ->where('tipe', 'ruang')
                ->where('status', 'Tersedia')
                ->where('user', null)
                ->etc()
            )
        );

        // 3. Create a booking that ended 30 minutes ago (within 1 hour post-buffer). It should show as 'Selesai Digunakan'
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'ruang',
            'nama_aset' => 'Ruang Meeting Buffer',
            'tanggal_mulai' => $now->copy()->subHours(2),
            'tanggal_selesai' => $now->copy()->subMinutes(30),
            'status' => 'on_proses',
        ]);

        $response = $this->actingAs($this->user)->get('/monitor');
        $assets = $response->original->getData()['page']['props']['assets'];
        $meetingBuffer = collect($assets)->firstWhere('nama_aset', 'Ruang Meeting Buffer');
        $this->assertEquals('Selesai Digunakan', $meetingBuffer['status']);
        $this->assertEquals($this->user->name ?? $this->user->username, $meetingBuffer['user']);

        // 4. Create a booking for 'Sedang Dipakai' (start_time <= now <= end_time, on_proses)
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'ruang',
            'nama_aset' => 'Ruang Meeting B',
            'tanggal_mulai' => $now->copy()->subHour(),
            'tanggal_selesai' => $now->copy()->addHour(),
            'status' => 'on_proses',
        ]);

        $response = $this->actingAs($this->user)->get('/monitor');
        $assets = $response->original->getData()['page']['props']['assets'];
        $meetingB = collect($assets)->firstWhere('nama_aset', 'Ruang Meeting B');
        $this->assertEquals('Sedang Dipakai', $meetingB['status']);
        $this->assertEquals($this->user->name ?? $this->user->username, $meetingB['user']);

        // 5. Create a booking for 'Dipesan' starting in 30 minutes (within 1 hour pre-buffer)
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'kendaraan',
            'nama_aset' => 'Avanza',
            'tanggal_mulai' => $now->copy()->addMinutes(30),
            'tanggal_selesai' => $now->copy()->addHours(2),
            'status' => 'on_proses',
        ]);

        $response = $this->actingAs($this->user)->get('/monitor');
        $assets = $response->original->getData()['page']['props']['assets'];
        $avanza = collect($assets)->firstWhere('nama_aset', 'Avanza');
        $this->assertEquals('Dipesan', $avanza['status']);
        $this->assertEquals($this->user->name ?? $this->user->username, $avanza['user']);

        // 6. Booking starting in 3 hours (> 1 hour) should show 'Dipesan' with user info (parity with mobile)
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'kendaraan',
            'nama_aset' => 'Innova',
            'tanggal_mulai' => $now->copy()->addHours(3),
            'tanggal_selesai' => $now->copy()->addHours(5),
            'status' => 'on_proses',
        ]);

        $response = $this->actingAs($this->user)->get('/monitor');
        $assets = $response->original->getData()['page']['props']['assets'];
        $innova = collect($assets)->firstWhere('nama_aset', 'Innova');
        $this->assertEquals('Dipesan', $innova['status']);
        $this->assertEquals($this->user->name ?? $this->user->username, $innova['user']);
        // 7. Booking starting 1 minute ago with status 'open' (submitted at 12:01 for 12:00) -> should show 'Menunggu Persetujuan'
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'ruang',
            'nama_aset' => 'Ruang Urgent',
            'tanggal_mulai' => $now->copy()->subMinute(),
            'tanggal_selesai' => $now->copy()->addHour(),
            'status' => 'open',
        ]);

        $response = $this->actingAs($this->user)->get('/monitor');
        $assets = $response->original->getData()['page']['props']['assets'];
        $urgent = collect($assets)->firstWhere('nama_aset', 'Ruang Urgent');
        $this->assertNotNull($urgent);
        $this->assertEquals('Menunggu Persetujuan', $urgent['status']);

        // Reset testing time
        Carbon::setTestNow();
    }

    public function test_web_and_mobile_monitor_assets_match_for_upcoming_and_ticket_status(): void
    {
        $now = Carbon::create(2026, 7, 13, 12, 0, 0);
        Carbon::setTestNow($now);

        $processingTicket = Ticket::create([
            'user_id' => $this->user->id,
            'unit_id' => $this->unit->id,
            'sub_unit_id' => $this->subUnit->id,
            'form_data' => [],
            'status' => 'on_proses',
        ]);

        // Booking starts 4 hours later, booking.status='open' but ticket.status='on_proses'
        RoomVehicleBooking::create([
            'ticket_id' => $processingTicket->id,
            'tipe' => 'kendaraan',
            'nama_aset' => 'Hiace',
            'tanggal_mulai' => $now->copy()->addHours(4),
            'tanggal_selesai' => $now->copy()->addHours(7),
            'status' => 'open',
        ]);

        $webResponse = $this->actingAs($this->user)->get('/monitor');
        $webResponse->assertStatus(200);
        $webAssets = collect($webResponse->original->getData()['page']['props']['assets']);
        $webHiace = $webAssets->firstWhere('nama_aset', 'Hiace');

        Sanctum::actingAs($this->user, ['*']);
        $apiResponse = $this->getJson('/api/monitor/assets');
        $apiResponse->assertOk();
        $apiAssets = collect($apiResponse->json('data'));
        $apiHiace = $apiAssets->firstWhere('nama_aset', 'Hiace');

        $this->assertNotNull($webHiace);
        $this->assertNotNull($apiHiace);
        $this->assertEquals($apiHiace['status'], $webHiace['status']);
        $this->assertEquals('Dipesan', $webHiace['status']);
        $this->assertEquals($apiHiace['user'], $webHiace['user']);

        Carbon::setTestNow();
    }

    public function test_multi_day_vehicle_and_room_bookings_appear_on_every_active_day_in_web_and_api_calendar(): void
    {
        $now = Carbon::create(2026, 12, 17, 9, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        // 1. Booking kendaraan 4 hari (17 Des 08:00 s/d 20 Des 17:00)
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'Kendaraan',
            'nama_aset' => 'Innova Putih',
            'tanggal_mulai' => Carbon::create(2026, 12, 17, 8, 0, 0, 'Asia/Jakarta'),
            'tanggal_selesai' => Carbon::create(2026, 12, 20, 17, 0, 0, 'Asia/Jakarta'),
            'status' => 'on_proses',
        ]);

        // 2. Booking ruangan yang mulai kemarin dan berakhir besok (16 Des 09:00 s/d 18 Des 15:00)
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'Ruangan',
            'nama_aset' => 'Aula Nurhayati RGI',
            'tanggal_mulai' => Carbon::create(2026, 12, 16, 9, 0, 0, 'Asia/Jakarta'),
            'tanggal_selesai' => Carbon::create(2026, 12, 18, 15, 0, 0, 'Asia/Jakarta'),
            'status' => 'open',
        ]);

        // 3. Booking yang berakhir tepat pukul 00:00:00 tidak boleh bocor ke hari kosong berikutnya
        RoomVehicleBooking::create([
            'ticket_id' => $this->ticket->id,
            'tipe' => 'Kendaraan',
            'nama_aset' => 'APV',
            'tanggal_mulai' => Carbon::create(2026, 12, 21, 10, 0, 0, 'Asia/Jakarta'),
            'tanggal_selesai' => Carbon::create(2026, 12, 22, 0, 0, 0, 'Asia/Jakarta'),
            'status' => 'on_proses',
        ]);

        // Cek Web Calendar (/monitor)
        $webResponse = $this->actingAs($this->user)->get('/monitor')->assertOk();
        $webCalendar = collect($webResponse->original->getData()['page']['props']['calendarData'])->keyBy('date');

        $this->assertFalse($webCalendar->has('2026-12-16'));
        foreach (['2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'] as $index => $date) {
            $this->assertTrue($webCalendar->has($date), "Web calendar missing date {$date}");
            $innova = collect($webCalendar[$date]['bookings'])->firstWhere('nama_aset', 'Innova Putih');
            $this->assertNotNull($innova, "Innova Putih missing on web calendar date {$date}");
            $this->assertTrue($innova['is_multi_day']);
            $this->assertSame($index + 1, $innova['day_index']);
            $this->assertSame(4, $innova['total_days']);
        }

        $innovaDay2Web = collect($webCalendar['2026-12-18']['bookings'])->firstWhere('nama_aset', 'Innova Putih');
        $this->assertSame('Sepanjang hari', $innovaDay2Web['waktu_hari_ini']);
        $this->assertTrue($innovaDay2Web['is_full_day']);

        $aulaDay2Web = collect($webCalendar['2026-12-17']['bookings'])->firstWhere('nama_aset', 'Aula Nurhayati RGI');
        $this->assertNotNull($aulaDay2Web);
        $this->assertSame(2, $aulaDay2Web['day_index']);
        $this->assertSame(3, $aulaDay2Web['total_days']);
        $this->assertSame('Sepanjang hari', $aulaDay2Web['waktu_hari_ini']);

        $aulaDay3Web = collect($webCalendar['2026-12-18']['bookings'])->firstWhere('nama_aset', 'Aula Nurhayati RGI');
        $this->assertNotNull($aulaDay3Web);
        $this->assertSame('00:00 - 15:00', $aulaDay3Web['waktu_hari_ini']);

        $this->assertTrue($webCalendar->has('2026-12-21'));
        $this->assertFalse($webCalendar->has('2026-12-22'));

        // Cek Mobile API Calendar (/api/monitor/calendar)
        Sanctum::actingAs($this->user, ['*']);
        $apiResponse = $this->getJson('/api/monitor/calendar')->assertOk();
        $apiCalendar = collect($apiResponse->json('data'))->keyBy('date');

        $this->assertFalse($apiCalendar->has('2026-12-16'));
        foreach (['2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'] as $index => $date) {
            $this->assertTrue($apiCalendar->has($date), "API calendar missing date {$date}");
            $innova = collect($apiCalendar[$date]['bookings'])->firstWhere('nama_aset', 'Innova Putih');
            $this->assertNotNull($innova, "Innova Putih missing on API calendar date {$date}");
            $this->assertTrue($innova['is_multi_day']);
            $this->assertSame($index + 1, $innova['day_index']);
            $this->assertSame(4, $innova['total_days']);
            $this->assertSame('17 Dec 08:00 - 20 Dec 17:00', $innova['waktu']);
        }

        $apiInnovaDay1 = collect($apiCalendar['2026-12-17']['bookings'])->firstWhere('nama_aset', 'Innova Putih');
        $apiInnovaDay2 = collect($apiCalendar['2026-12-18']['bookings'])->firstWhere('nama_aset', 'Innova Putih');
        $apiInnovaDay4 = collect($apiCalendar['2026-12-20']['bookings'])->firstWhere('nama_aset', 'Innova Putih');
        $this->assertSame('08:00 - 23:59', $apiInnovaDay1['waktu_hari_ini']);
        $this->assertSame('Sepanjang hari', $apiInnovaDay2['waktu_hari_ini']);
        $this->assertSame('00:00 - 17:00', $apiInnovaDay4['waktu_hari_ini']);

        // Ruangan yang dimulai kemarin juga tampil di Mobile API hari ini dan besok
        $this->assertNotNull(collect($apiCalendar['2026-12-17']['bookings'])->firstWhere('nama_aset', 'Aula Nurhayati RGI'));
        $this->assertNotNull(collect($apiCalendar['2026-12-18']['bookings'])->firstWhere('nama_aset', 'Aula Nurhayati RGI'));

        // Midnight end tidak bocor ke 2026-12-22
        $this->assertTrue($apiCalendar->has('2026-12-21'));
        $this->assertFalse($apiCalendar->has('2026-12-22'));

        Carbon::setTestNow();
    }
}
