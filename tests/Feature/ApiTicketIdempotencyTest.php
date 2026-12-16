<?php

namespace Tests\Feature;

use App\Models\FormField;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiTicketIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function createService(): array
    {
        $unit = Unit::create([
            'nama_unit' => 'IT Support',
            'deskripsi' => 'Layanan IT',
            'aktif' => true,
        ]);

        $subUnit = SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Perbaikan Perangkat',
            'deskripsi' => 'Layanan perbaikan',
            'aktif' => true,
        ]);

        $field = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Kendala',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 1,
        ]);

        return [$unit, $subUnit, $field];
    }

    public function test_duplicate_idempotency_key_returns_same_ticket_without_creating_duplicate(): void
    {
        $user = User::factory()->create();
        [, $subUnit, $field] = $this->createService();

        Sanctum::actingAs($user, ['*']);

        $key = 'q_1765890000000_123456';
        $payload = [
            'sub_unit_id' => $subUnit->id,
            'priority' => 'normal',
            'form_data' => json_encode([(string) $field->id => 'Laptop mati mendadak']),
        ];

        $first = $this->postJson('/api/tickets', $payload, ['X-Idempotency-Key' => $key]);
        $first->assertCreated();
        $firstTicketId = $first->json('data.id');
        $this->assertNotEmpty($firstTicketId);
        $this->assertSame(1, Ticket::count());

        $retry = $this->postJson('/api/tickets', $payload, ['X-Idempotency-Key' => $key]);
        $retry->assertOk();
        $this->assertSame($firstTicketId, $retry->json('data.id'));
        $this->assertSame(1, Ticket::count());
    }

    public function test_idempotency_key_is_isolated_per_actor_and_omitted_key_creates_separate_tickets(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        [, $subUnit, $field] = $this->createService();

        $sharedKey = 'q_1765890000999_654321';

        Sanctum::actingAs($userA, ['*']);
        $resA = $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => json_encode([(string) $field->id => 'Tiket User A']),
        ], ['X-Idempotency-Key' => $sharedKey]);
        $resA->assertCreated();

        Sanctum::actingAs($userB, ['*']);
        $resB = $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => json_encode([(string) $field->id => 'Tiket User B']),
        ], ['X-Idempotency-Key' => $sharedKey]);
        $resB->assertCreated();
        $this->assertNotSame($resA->json('data.id'), $resB->json('data.id'));
        $this->assertSame(2, Ticket::count());

        // Without X-Idempotency-Key header -> creates distinct tickets normally
        $plain1 = $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => json_encode([(string) $field->id => 'Tanpa header 1']),
        ]);
        $plain2 = $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => json_encode([(string) $field->id => 'Tanpa header 2']),
        ]);
        $plain1->assertCreated();
        $plain2->assertCreated();
        $this->assertSame(4, Ticket::count());
    }

    public function test_failed_validation_does_not_block_resubmission_with_same_idempotency_key(): void
    {
        $user = User::factory()->create();
        [, $subUnit, $field] = $this->createService();
        Sanctum::actingAs($user, ['*']);

        $key = 'q_1765890000111_777888';

        // Trigger validation failure (missing sub_unit_id)
        $bad = $this->postJson('/api/tickets', ['priority' => 'normal'], ['X-Idempotency-Key' => $key]);
        $bad->assertStatus(422);
        $this->assertSame(0, Ticket::count());

        // Subsequent fixed request with the SAME idempotency key succeeds
        $fixed = $this->postJson('/api/tickets', [
            'sub_unit_id' => $subUnit->id,
            'form_data' => json_encode([(string) $field->id => 'Sudah diperbaiki']),
        ], ['X-Idempotency-Key' => $key]);
        $fixed->assertCreated();
        $this->assertSame(1, Ticket::count());
    }
}
