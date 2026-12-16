<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\SlaConfig;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketSlaTracking;
use App\Models\Unit;
use App\Models\User;
use App\Services\TicketFormEditor;
use Carbon\Carbon;
use Database\Seeders\SlaConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MobileSlaPriorityTest extends TestCase
{
    use RefreshDatabase;

    private Unit $itUnit;

    private SubUnit $itSubUnit;

    private FormField $field;

    protected function setUp(): void
    {
        parent::setUp();
        SlaConfig::clearThresholdCache();
        $this->seed(SlaConfigSeeder::class);

        $this->itUnit = Unit::create([
            'nama_unit' => 'IT',
            'deskripsi' => 'Unit IT',
            'aktif' => true,
        ]);

        $this->itSubUnit = SubUnit::create([
            'unit_id' => $this->itUnit->id,
            'nama_layanan' => 'Akun & Reset Sandi',
            'deskripsi' => 'Permintaan reset sandi atau pembuatan akun',
            'aktif' => true,
        ]);

        $this->field = FormField::create([
            'sub_unit_id' => $this->itSubUnit->id,
            'label' => 'Kendala',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        SlaConfig::clearThresholdCache();
        parent::tearDown();
    }

    public function test_mobile_ticket_creation_normalizes_normal_and_omitted_priority_and_sets_full_sla_deadlines(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-13 09:00:00'));

        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        // 1. Mobile sends legacy 'normal' priority
        $resNormal = $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->itSubUnit->id,
            'priority' => 'normal',
            'form_data' => json_encode([(string) $this->field->id => 'Lupa kata sandi email']),
        ]);

        $resNormal->assertCreated();
        $ticketNormal = Ticket::findOrFail((int) str_replace('-', '', (string) $resNormal->json('data.id')));
        $slaNormal = $ticketNormal->slaTracking()->firstOrFail();

        $this->assertSame('Sedang', $ticketNormal->priority);
        $this->assertSame('2026-07-13 10:00:00', $slaNormal->sla_response_deadline->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-14 09:00:00', $slaNormal->sla_resolution_deadline->format('Y-m-d H:i:s'));

        // 2. Mobile omits priority field completely
        $resOmitted = $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->itSubUnit->id,
            'form_data' => json_encode([(string) $this->field->id => 'Buat akun baru']),
        ]);

        $resOmitted->assertCreated();
        $ticketOmitted = Ticket::findOrFail((int) str_replace('-', '', (string) $resOmitted->json('data.id')));
        $slaOmitted = $ticketOmitted->slaTracking()->firstOrFail();

        $this->assertSame('Sedang', $ticketOmitted->priority);
        $this->assertSame('2026-07-13 10:00:00', $slaOmitted->sla_response_deadline->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-14 09:00:00', $slaOmitted->sla_resolution_deadline->format('Y-m-d H:i:s'));
    }

    public function test_mobile_ticket_creation_respects_it_subunit_specific_sla_config_when_priority_is_normal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-13 09:00:00'));

        SlaConfig::create([
            'sub_unit_id' => $this->itSubUnit->id,
            'priority' => 'Sedang',
            'jenis' => 'respon',
            'threshold_minutes' => 90,
        ]);
        SlaConfig::create([
            'sub_unit_id' => $this->itSubUnit->id,
            'priority' => 'Sedang',
            'jenis' => 'penyelesaian',
            'threshold_minutes' => 960,
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->itSubUnit->id,
            'priority' => 'normal',
            'form_data' => json_encode([(string) $this->field->id => 'Reset 2FA']),
        ]);

        $response->assertCreated();
        $ticket = Ticket::findOrFail((int) str_replace('-', '', (string) $response->json('data.id')));
        $sla = $ticket->slaTracking()->firstOrFail();

        $this->assertSame('Sedang', $ticket->priority);
        // 90m response -> 10:30 same day
        $this->assertSame('2026-07-13 10:30:00', $sla->sla_response_deadline->format('Y-m-d H:i:s'));
        // 960m = 2 working days -> Wednesday 09:00
        $this->assertSame('2026-07-15 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));
    }

    public function test_mobile_ticket_creation_rejects_unrecognized_priority(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/tickets', [
            'sub_unit_id' => $this->itSubUnit->id,
            'priority' => 'super_fast_unknown',
            'form_data' => json_encode([(string) $this->field->id => 'Tes invalid priority']),
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['priority']);
    }

    public function test_mobile_admin_change_priority_normalizes_aliases_and_recalculates_deadlines(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-13 09:00:00'));

        if (Role::where('name', 'admin')->where('guard_name', 'admin')->doesntExist()) {
            Role::create(['name' => 'admin', 'guard_name' => 'admin']);
        }

        $admin = Admin::create([
            'username' => 'it_admin_api',
            'email' => 'it_admin_api@test.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole('admin');
        $admin->units()->attach($this->itUnit->id);

        $user = User::factory()->create();

        // Simulate a legacy broken ticket that still had 'normal' stored with wrong 60m resolution deadline
        $ticket = Ticket::create([
            'user_id' => $user->id,
            'unit_id' => $this->itUnit->id,
            'sub_unit_id' => $this->itSubUnit->id,
            'form_data' => [(string) $this->field->id => 'Masalah akun'],
            'status' => 'open',
            'priority' => 'normal',
            'source' => 'mobile',
        ]);

        TicketSlaTracking::create([
            'ticket_id' => $ticket->id,
            'sla_response_deadline' => Carbon::parse('2026-07-13 10:00:00'),
            'sla_resolution_deadline' => Carbon::parse('2026-07-13 10:00:00'),
            'current_tier' => 0,
        ]);

        Sanctum::actingAs($admin, ['*']);

        // Normalizing legacy 'normal' -> 'Sedang' repairs the resolution deadline to 480m
        $repairRes = $this->patchJson("/api/tickets/{$ticket->id}/priority", [
            'priority' => 'normal',
        ]);

        $repairRes->assertOk();
        $ticket->refresh();
        $sla = $ticket->slaTracking()->firstOrFail();
        $this->assertSame('Sedang', $ticket->priority);
        $this->assertSame('2026-07-14 09:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));

        // Updating with English alias 'urgent' -> 'Urgen' (15m respon / 120m penyelesaian)
        $urgentRes = $this->patchJson("/api/tickets/{$ticket->id}/priority", [
            'priority' => 'urgent',
        ]);

        $urgentRes->assertOk();
        $ticket->refresh();
        $sla->refresh();
        $this->assertSame('Urgen', $ticket->priority);
        $this->assertSame('2026-07-13 09:15:00', $sla->sla_response_deadline->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-13 11:00:00', $sla->sla_resolution_deadline->format('Y-m-d H:i:s'));

        // Reject unrecognized priority strings
        $invalidRes = $this->patchJson("/api/tickets/{$ticket->id}/priority", [
            'priority' => 'invalid_tier',
        ]);
        $invalidRes->assertUnprocessable();
        $invalidRes->assertJsonValidationErrors(['priority']);
    }

    public function test_ticket_form_editor_handles_legacy_normal_priority_without_blocking_form_edits(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-13 09:00:00'));

        if (Role::where('name', 'admin')->where('guard_name', 'admin')->doesntExist()) {
            Role::create(['name' => 'admin', 'guard_name' => 'admin']);
        }

        $admin = Admin::create([
            'username' => 'it_editor_admin',
            'email' => 'it_editor_admin@test.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole('admin');
        $admin->units()->attach($this->itUnit->id);

        $user = User::factory()->create();

        $ticket = Ticket::create([
            'user_id' => $user->id,
            'unit_id' => $this->itUnit->id,
            'sub_unit_id' => $this->itSubUnit->id,
            'form_data' => [(string) $this->field->id => 'Kendala awal'],
            'status' => 'open',
            'priority' => 'normal',
            'source' => 'mobile',
        ]);

        // Editing form fields only (priority omitted/null) should succeed cleanly
        $history = TicketFormEditor::apply(
            $ticket,
            [(string) $this->field->id => 'Kendala diperbarui'],
            null,
            'Melengkapi detail kendala user',
            $admin,
        );

        $this->assertNotNull($history);
        $this->assertSame('normal', $ticket->fresh()->priority);

        // Passing an alias like 'high' normalizes to 'Tinggi'
        TicketFormEditor::apply(
            $ticket->fresh(),
            [(string) $this->field->id => 'Kendala diperbarui'],
            'high',
            'Kenaikan prioritas ke tinggi',
            $admin,
        );

        $this->assertSame('Tinggi', $ticket->fresh()->priority);
    }
}
