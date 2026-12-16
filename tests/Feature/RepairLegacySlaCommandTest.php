<?php

namespace Tests\Feature;

use App\Models\SlaConfig;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketSlaTracking;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\SlaConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepairLegacySlaCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Unit $itUnit;

    private SubUnit $itSubUnit;

    protected function setUp(): void
    {
        parent::setUp();
        SlaConfig::clearThresholdCache();
        $this->seed(SlaConfigSeeder::class);

        $this->user = User::factory()->create();

        $this->itUnit = Unit::create([
            'nama_unit' => 'IT',
            'deskripsi' => 'Unit IT',
            'aktif' => true,
        ]);

        $this->itSubUnit = SubUnit::create([
            'unit_id' => $this->itUnit->id,
            'nama_layanan' => 'Akun & Reset Sandi',
            'deskripsi' => 'Layanan IT tanpa jadwal window',
            'aktif' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        SlaConfig::clearThresholdCache();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $ticketOverrides
     * @param  array<string, mixed>  $slaOverrides
     * @return array{0: Ticket, 1: TicketSlaTracking}
     */
    private function createLegacyTicket(Carbon $createdAt, array $ticketOverrides = [], array $slaOverrides = []): array
    {
        Carbon::setTestNow($createdAt);

        $ticket = Ticket::create(array_merge([
            'user_id' => $this->user->id,
            'unit_id' => $this->itUnit->id,
            'sub_unit_id' => $this->itSubUnit->id,
            'form_data' => ['kendala' => 'Masalah akun'],
            'status' => 'solve',
            'priority' => 'normal',
            'source' => 'mobile',
        ], $ticketOverrides));

        $sla = TicketSlaTracking::create(array_merge([
            'ticket_id' => $ticket->id,
            'sla_response_deadline' => Carbon::parse('2026-07-13 10:00:00'),
            'sla_resolution_deadline' => Carbon::parse('2026-07-13 10:00:00'),
            'responded_at' => Carbon::parse('2026-07-13 09:30:00'),
            'resolved_at' => Carbon::parse('2026-07-13 13:00:00'),
            'paused_at' => null,
            'total_paused_minutes' => 0,
            'current_tier' => 0,
            'is_response_breached' => false,
            'is_resolution_breached' => true,
            'is_response_half_warned' => false,
            'is_resolution_half_warned' => true,
        ], $slaOverrides));

        Carbon::setTestNow();

        return [$ticket, $sla];
    }

    public function test_finished_it_ticket_with_normal_priority_clears_false_breach_supports_dry_run_and_is_idempotent(): void
    {
        [$ticket, $sla] = $this->createLegacyTicket(Carbon::parse('2026-07-13 09:00:00'));

        // Dry run must report changes without modifying DB
        $this->artisan('sla:repair-legacy-priority --dry-run')
            ->expectsOutputToContain('[DRY RUN] 1 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('normal', $ticket->priority);
        $this->assertSame('2026-07-13 10:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertTrue($sla->is_resolution_breached);

        // Live run repairs priority, resolution deadline (480m = Tue 09:00), and clears false breach
        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('1 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('Sedang', $ticket->priority);
        $this->assertSame('2026-07-13 10:00:00', $sla->sla_response_deadline->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-14 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($sla->is_response_breached);
        $this->assertFalse($sla->is_resolution_breached);

        // Re-running is idempotent
        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('0 tiket diperbaiki (0 breach palsu dibersihkan)')
            ->assertExitCode(0);
    }

    public function test_finished_ticket_that_was_genuinely_late_keeps_breach_true(): void
    {
        [$ticket, $sla] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            [],
            [
                'resolved_at' => Carbon::parse('2026-07-15 10:00:00'),
                'is_resolution_breached' => true,
            ],
        );

        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('1 tiket diperbaiki (0 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('Sedang', $ticket->priority);
        $this->assertSame('2026-07-14 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertTrue($sla->is_resolution_breached);
    }

    public function test_finished_ticket_with_pause_minutes_recalculates_deadline_including_pause_credit(): void
    {
        [$ticket, $sla] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            [],
            [
                'sla_response_deadline' => Carbon::parse('2026-07-13 10:00:00'),
                'sla_resolution_deadline' => Carbon::parse('2026-07-13 12:00:00'),
                'responded_at' => Carbon::parse('2026-07-13 09:30:00'),
                'resolved_at' => Carbon::parse('2026-07-14 10:30:00'),
                'total_paused_minutes' => 120,
                'is_resolution_breached' => true,
            ],
        );

        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('1 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('Sedang', $ticket->priority);
        // 480 + 120 = 600 working minutes from Mon 09:00 -> Tue 11:00
        $this->assertSame('2026-07-14 11:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($sla->is_resolution_breached);
    }

    public function test_scheduled_window_ticket_normalizes_priority_without_overwriting_scheduled_deadline(): void
    {
        [$ticket, $sla] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            [],
            [
                'sla_resolution_starts_at' => Carbon::parse('2026-07-13 00:00:00'),
                'sla_resolution_base_deadline' => Carbon::parse('2026-07-17 23:59:59'),
                'sla_resolution_deadline' => Carbon::parse('2026-07-17 23:59:59'),
                'resolved_at' => Carbon::parse('2026-07-17 15:00:00'),
                'is_resolution_breached' => false,
            ],
        );

        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('1 tiket diperbaiki')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('Sedang', $ticket->priority);
        $this->assertSame('2026-07-17 23:59:59', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
    }

    public function test_active_ticket_with_normal_priority_clears_false_breach_and_half_warning(): void
    {
        [$ticket, $sla] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            ['status' => 'on_proses'],
            [
                'resolved_at' => null,
                'is_resolution_breached' => true,
                'is_resolution_half_warned' => true,
            ],
        );

        Carbon::setTestNow(Carbon::parse('2026-07-13 11:00:00'));

        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('1 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('Sedang', $ticket->priority);
        $this->assertSame('2026-07-14 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($sla->is_resolution_breached);
        // Remaining working mins at Mon 11:00 until Tue 09:00 = 360m > 240m (half of 480m)
        $this->assertFalse($sla->is_resolution_half_warned);
    }

    public function test_forced_ticket_option_repairs_finished_ticket_already_changed_to_canonical_priority(): void
    {
        [$ticket, $sla] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            ['priority' => 'Sedang', 'status' => 'solve'],
        );

        // Default run skips already-canonical priorities
        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('0 tiket diperbaiki')
            ->assertExitCode(0);

        $sla->refresh();
        $this->assertSame('2026-07-13 10:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertTrue($sla->is_resolution_breached);

        // Forced --ticket=<formatted_id> recalculates tracking and clears false breach
        $this->artisan('sla:repair-legacy-priority', [
            '--ticket' => [$ticket->formatted_id],
        ])
            ->expectsOutputToContain('1 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $sla->refresh();
        $this->assertSame('2026-07-14 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($sla->is_resolution_breached);
    }

    public function test_ticket_with_form_deadline_updates_policy_and_keeps_max_of_policy_and_form(): void
    {
        [$ticketShort, $slaShort] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            [],
            [
                'sla_resolution_deadline' => Carbon::parse('2026-07-13 23:59:59'),
                'sla_resolution_policy_deadline' => Carbon::parse('2026-07-13 10:00:00'),
                'sla_resolution_form_deadline' => Carbon::parse('2026-07-13 23:59:59'),
                'resolved_at' => Carbon::parse('2026-07-14 08:30:00'),
                'is_resolution_breached' => true,
            ],
        );

        [$ticketLong, $slaLong] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            [],
            [
                'sla_resolution_deadline' => Carbon::parse('2026-07-17 23:59:59'),
                'sla_resolution_policy_deadline' => Carbon::parse('2026-07-13 10:00:00'),
                'sla_resolution_form_deadline' => Carbon::parse('2026-07-17 23:59:59'),
                'resolved_at' => Carbon::parse('2026-07-15 10:00:00'),
                'is_resolution_breached' => false,
            ],
        );

        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('2 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $slaShort->refresh();
        $this->assertSame('2026-07-14 09:00:00', $slaShort->sla_resolution_policy_deadline->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-14 09:00:00', $slaShort->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($slaShort->is_resolution_breached);

        $slaLong->refresh();
        $this->assertSame('2026-07-14 09:00:00', $slaLong->sla_resolution_policy_deadline->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-17 23:59:59', $slaLong->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($slaLong->is_resolution_breached);
    }

    public function test_repair_never_shrinks_shorter_configured_response_deadline_or_adds_retroactive_breach(): void
    {
        SlaConfig::whereNull('sub_unit_id')
            ->where('priority', 'Sedang')
            ->where('jenis', 'respon')
            ->update(['threshold_minutes' => 20]);

        [$ticket, $sla] = $this->createLegacyTicket(
            Carbon::parse('2026-07-13 09:00:00'),
            [],
            [
                // Previously granted 60m response deadline (10:00), responded at 09:40 -> NOT breached
                'sla_response_deadline' => Carbon::parse('2026-07-13 10:00:00'),
                'responded_at' => Carbon::parse('2026-07-13 09:40:00'),
                'is_response_breached' => false,
                // Resolution fell back to 60m (10:00), resolved at 10:30 -> falsely breached
                'sla_resolution_deadline' => Carbon::parse('2026-07-13 10:00:00'),
                'resolved_at' => Carbon::parse('2026-07-13 10:30:00'),
                'is_resolution_breached' => true,
            ],
        );

        $this->artisan('sla:repair-legacy-priority')
            ->expectsOutputToContain('1 tiket diperbaiki (1 breach palsu dibersihkan)')
            ->assertExitCode(0);

        $ticket->refresh();
        $sla->refresh();

        $this->assertSame('Sedang', $ticket->priority);
        // Must NOT shrink response deadline down to 09:20 or mark response breached!
        $this->assertSame('2026-07-13 10:00:00', $sla->sla_response_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($sla->is_response_breached);
        // Must still extend resolution deadline to 480m and clear false resolution breach
        $this->assertSame('2026-07-14 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
        $this->assertFalse($sla->is_resolution_breached);
    }
}
