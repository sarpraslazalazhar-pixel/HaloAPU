<?php

namespace Tests\Feature;

use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardYearlyStatsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private SubUnit $subUnit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 6, 15)->setTime(10, 0));

        $this->user = User::factory()->create();
        $unit = Unit::create(['nama_unit' => 'Umum', 'deskripsi' => 'Unit', 'aktif' => true]);
        $this->subUnit = SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Kerusakan Umum',
            'deskripsi' => 'Layanan umum',
            'aktif' => true,
            'is_monitored' => false,
        ]);

        $this->makeTicket('open', '2026-03-01 08:00:00');
        $this->makeTicket('solve', '2026-04-01 08:00:00');
        $this->makeTicket('open', '2025-11-01 08:00:00');
        $this->makeTicket('solve', '2025-12-01 08:00:00');
        $this->makeTicket('solve', '2025-12-02 08:00:00');
    }

    private function makeTicket(string $status, string $createdAt): void
    {
        $ticket = Ticket::create([
            'user_id' => $this->user->id,
            'sub_unit_id' => $this->subUnit->id,
            'unit_id' => $this->subUnit->unit_id,
            'form_data' => ['1' => 'Uji'],
            'status' => $status,
            'priority' => 'normal',
            'source' => 'web',
        ]);
        $ticket->forceFill(['created_at' => $createdAt])->save();
    }

    public function test_api_dashboard_stats_default_tahun_berjalan(): void
    {
        Sanctum::actingAs($this->user, ['*']);

        $data = $this->getJson('/api/dashboard')->assertOk()->json('data');

        $this->assertSame(2026, $data['year']);
        $this->assertSame(1, $data['stats']['menunggu']);
        $this->assertSame(1, $data['stats']['selesai']);
    }

    public function test_api_dashboard_stats_mengikuti_query_tahun(): void
    {
        Sanctum::actingAs($this->user, ['*']);

        $data = $this->getJson('/api/dashboard?year=2025')->assertOk()->json('data');

        $this->assertSame(2025, $data['year']);
        $this->assertSame(1, $data['stats']['menunggu']);
        $this->assertSame(2, $data['stats']['selesai']);
    }

    public function test_dashboard_web_user_stats_per_tahun(): void
    {
        $this->actingAs($this->user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('User/Dashboard')
                ->where('year', 2026)
                ->where('stats.aktif', 1)
                ->where('stats.selesai', 1));
    }
}
