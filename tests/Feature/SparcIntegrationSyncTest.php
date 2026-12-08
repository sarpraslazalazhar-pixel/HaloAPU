<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FormField;
use App\Models\SubUnit;
use App\Models\SystemConfig;
use App\Models\Ticket;
use App\Models\TicketLog;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\SparcPublishLinkReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SparcIntegrationSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $token = 'test-sparc-sync-secret-token';

    private Unit $humasUnit;

    private Unit $otherUnit;

    private SubUnit $reelsSubUnit;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();

        SystemConfig::setValue('sparc_api_token', $this->token);

        $this->humasUnit = Unit::create([
            'nama_unit' => 'Humas',
            'deskripsi' => 'Unit Hubungan Masyarakat',
            'aktif' => true,
        ]);

        $this->otherUnit = Unit::create([
            'nama_unit' => 'IT Support',
            'deskripsi' => 'Unit Teknologi Informasi',
            'aktif' => true,
        ]);

        $this->reelsSubUnit = SubUnit::create([
            'unit_id' => $this->humasUnit->id,
            'nama_layanan' => 'Pembuatan Video/Reels',
            'aktif' => true,
        ]);

        FormField::create([
            'sub_unit_id' => $this->reelsSubUnit->id,
            'label' => 'Judul Konten',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 1,
        ]);

        $this->requester = User::create([
            'username' => 'pemohon.sparc',
            'name' => 'Pemohon Uji',
            'email' => 'pemohon.sparc@example.test',
            'password' => Hash::make('secret123'),
            'no_wa' => '081234567890',
        ]);
    }

    public function test_new_sparc_endpoints_require_valid_bearer_token(): void
    {
        $ticket = $this->createTicket();

        $this->getJson('/api/integrations/sparc/humas-accounts')->assertStatus(401);

        $this->withToken('invalid-token')
            ->postJson("/api/integrations/sparc/tickets/{$ticket->id}/publish-reminder", [])
            ->assertStatus(401);

        $this->withToken('invalid-token')
            ->postJson("/api/integrations/sparc/tickets/{$ticket->id}/deliverable", [
                'deliverable_url' => 'https://instagram.com/reel/abc123',
            ])
            ->assertStatus(401);
    }

    public function test_humas_accounts_returns_humas_admins_only_without_sensitive_fields(): void
    {
        $role = Role::firstOrCreate([
            'name' => 'Operator Humas',
            'guard_name' => 'admin',
        ]);

        $humasAdmin = Admin::create([
            'username' => 'humas.andi',
            'name' => 'Andi Humas',
            'email' => 'andi.humas@example.test',
            'password' => Hash::make('secret123'),
            'no_wa' => '081299988877',
            'avatar_path' => 'avatars/andi.png',
            'fcm_token' => 'secret-fcm-token',
            'remember_token' => 'secret-remember',
        ]);
        $humasAdmin->units()->attach($this->humasUnit->id);
        $humasAdmin->assignRole($role);

        $otherAdmin = Admin::create([
            'username' => 'it.budi',
            'name' => 'Budi IT',
            'email' => 'budi.it@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $otherAdmin->units()->attach($this->otherUnit->id);

        $response = $this->withToken($this->token)
            ->getJson('/api/integrations/sparc/humas-accounts');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $humasAdmin->id)
            ->assertJsonPath('data.0.name', 'Andi Humas')
            ->assertJsonPath('data.0.username', 'humas.andi')
            ->assertJsonPath('data.0.email', 'andi.humas@example.test')
            ->assertJsonPath('data.0.no_wa', '081299988877')
            ->assertJsonPath('data.0.role', 'Operator Humas')
            ->assertJsonPath('data.0.is_active', true);

        $account = $response->json('data.0');
        $this->assertStringContainsString('api/attachments/serve?path=avatars/andi.png', (string) $account['avatar_url']);
        $this->assertArrayNotHasKey('password', $account);
        $this->assertArrayNotHasKey('remember_token', $account);
        $this->assertArrayNotHasKey('fcm_token', $account);
        $this->assertArrayNotHasKey('device_id', $account);
    }

    public function test_publish_reminder_notifies_humas_admins_and_assigned_admin_once_each(): void
    {
        $humasOne = Admin::create([
            'username' => 'humas.satu',
            'name' => 'Humas Satu',
            'email' => 'humas1@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $humasOne->units()->attach($this->humasUnit->id);

        $humasTwo = Admin::create([
            'username' => 'humas.dua',
            'name' => 'Humas Dua',
            'email' => 'humas2@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $humasTwo->units()->attach($this->humasUnit->id);

        $externalAssigned = Admin::create([
            'username' => 'assigned.ext',
            'name' => 'Assigned Operator',
            'email' => 'assigned@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $externalAssigned->units()->attach($this->otherUnit->id);

        // Create ticket where externalAssigned is assigned (so total unique = 2 Humas + 1 assigned = 3)
        $ticket = $this->createTicket(['assigned_admin_id' => $externalAssigned->id]);

        Cache::put('unread_notif_'.Admin::class."_{$humasOne->id}", 5, 300);

        $response = $this->withToken($this->token)
            ->postJson("/api/integrations/sparc/tickets/{$ticket->formatted_id}/publish-reminder", [
                'message' => 'Mohon segera input link reels yang sudah tayang.',
                'content_id' => 'cnt-9988',
                'title' => 'Reels Wisuda 2026',
                'sparc_url' => 'https://sparc.example.test/contents/cnt-9988',
            ]);

        $response->assertOk()
            ->assertJsonPath('notified_count', 3);

        $this->assertNull(Cache::get('unread_notif_'.Admin::class."_{$humasOne->id}"));
        $this->assertCount(1, $humasOne->fresh()->notifications);
        $this->assertCount(1, $humasTwo->fresh()->notifications);
        $this->assertCount(1, $externalAssigned->fresh()->notifications);

        $stored = $humasOne->fresh()->notifications->first();
        $this->assertSame(SparcPublishLinkReminderNotification::class, $stored->type);
        $this->assertSame('sparc_publish_link_reminder', $stored->data['type']);
        $this->assertSame($ticket->id, $stored->data['ticket_id']);
        $this->assertSame('cnt-9988', $stored->data['content_id']);
        $this->assertSame('Reels Wisuda 2026', $stored->data['content_title']);
        $this->assertSame('https://sparc.example.test/contents/cnt-9988', $stored->data['sparc_url']);
        $this->assertSame('Mohon segera input link reels yang sudah tayang.', $stored->data['message']);
    }

    public function test_publish_reminder_rejects_unsafe_sparc_url_and_returns_404_for_missing_ticket(): void
    {
        $ticket = $this->createTicket();

        $this->withToken($this->token)
            ->postJson("/api/integrations/sparc/tickets/{$ticket->id}/publish-reminder", [
                'sparc_url' => 'javascript:alert(1)',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sparc_url']);

        $this->withToken($this->token)
            ->postJson('/api/integrations/sparc/tickets/999999999/publish-reminder', [])
            ->assertStatus(404);
    }

    public function test_update_deliverable_succeeds_even_when_ticket_is_solved_and_logs_timeline(): void
    {
        $humasActor = Admin::create([
            'username' => 'humas.editor',
            'name' => 'Editor Humas',
            'email' => 'editor@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $humasActor->units()->attach($this->humasUnit->id);

        $ticket = $this->createTicket([
            'status' => 'solve',
        ]);

        $response = $this->withToken($this->token)
            ->postJson("/api/integrations/sparc/tickets/{$ticket->formatted_id}/deliverable", [
                'deliverable_url' => 'https://www.instagram.com/reel/Cxyz12345/',
                'catatan' => 'Konten telah dipublikasikan di Instagram.',
                'actor_name' => 'Editor Humas',
                'actor_email' => 'editor@example.test',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.rawTicketId', (string) $ticket->id)
            ->assertJsonPath('data.haloapuStatus', 'solve')
            ->assertJsonPath('data.deliverableUrl', 'https://www.instagram.com/reel/Cxyz12345/');

        $freshTicket = $ticket->fresh();
        $this->assertSame('https://www.instagram.com/reel/Cxyz12345/', $freshTicket->deliverable_url);
        $this->assertSame('solve', $freshTicket->status);

        $log = TicketLog::where('ticket_id', $ticket->id)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($humasActor->id, $log->admin_id);
        $this->assertSame('deliverable', $log->aksi);
        $this->assertStringContainsString('Konten telah dipublikasikan di Instagram.', $log->catatan);
        $this->assertStringContainsString('https://www.instagram.com/reel/Cxyz12345/', $log->catatan);
    }

    public function test_update_deliverable_validates_url_and_returns_404_when_ticket_missing(): void
    {
        $ticket = $this->createTicket();

        $this->withToken($this->token)
            ->postJson("/api/integrations/sparc/tickets/{$ticket->id}/deliverable", [
                'deliverable_url' => 'javascript:alert(1)',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['deliverable_url']);

        $this->withToken($this->token)
            ->postJson('/api/integrations/sparc/tickets/999-999-999/deliverable', [
                'deliverable_url' => 'https://instagram.com/p/valid',
            ])
            ->assertStatus(404);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createTicket(array $overrides = []): Ticket
    {
        return Ticket::create(array_merge([
            'user_id' => $this->requester->id,
            'unit_id' => $this->humasUnit->id,
            'sub_unit_id' => $this->reelsSubUnit->id,
            'form_data' => [
                'Judul Konten' => 'Reels Sosialisasi Kampus',
            ],
            'status' => 'on_proses',
            'priority' => 'Tinggi',
        ], $overrides));
    }
}
