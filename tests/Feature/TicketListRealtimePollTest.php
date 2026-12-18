<?php

namespace Tests\Feature;

use App\Events\TicketListUpdated;
use App\Models\Admin;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TicketListRealtimePollTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unitA;

    private Unit $unitB;

    private SubUnit $subUnitA;

    private SubUnit $subUnitB;

    private User $requester;

    private User $otherUser;

    private Admin $operatorA;

    private Admin $operatorB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);

        $this->unitA = Unit::create(['nama_unit' => 'Unit IT', 'deskripsi' => 'IT', 'aktif' => true]);
        $this->unitB = Unit::create(['nama_unit' => 'Unit Keuangan', 'deskripsi' => 'Keuangan', 'aktif' => true]);

        $this->subUnitA = SubUnit::create([
            'unit_id' => $this->unitA->id,
            'nama_layanan' => 'Jaringan & Server',
            'deskripsi' => 'Layanan IT',
            'aktif' => true,
        ]);

        $this->subUnitB = SubUnit::create([
            'unit_id' => $this->unitB->id,
            'nama_layanan' => 'Pengajuan Anggaran',
            'deskripsi' => 'Layanan Keuangan',
            'aktif' => true,
        ]);

        $this->requester = User::factory()->create([
            'username' => 'pemohon_list',
            'email' => 'pemohon_list@example.com',
        ]);

        $this->otherUser = User::factory()->create([
            'username' => 'user_lain_list',
            'email' => 'user_lain_list@example.com',
        ]);

        $this->operatorA = Admin::factory()->create([
            'username' => 'op_it_list',
            'email' => 'op_it_list@example.com',
        ]);
        $this->operatorA->assignRole('Operator');
        $this->operatorA->units()->attach($this->unitA->id);

        $this->operatorB = Admin::factory()->create([
            'username' => 'op_keu_list',
            'email' => 'op_keu_list@example.com',
        ]);
        $this->operatorB->assignRole('Operator');
        $this->operatorB->units()->attach($this->unitB->id);
    }

    public function test_admin_poll_matches_index_signature_detects_changes_and_isolates_units(): void
    {
        $ticket1 = Ticket::create([
            'user_id' => $this->requester->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket awal IT'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);
        Ticket::whereKey($ticket1->id)->update(['created_at' => now()->subMinutes(5)]);

        $initialSignature = null;

        $this->actingAs($this->operatorA, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'masuk']))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$initialSignature): void {
                $page->component('Admin/Tiketing/Index')
                    ->has('pollSignature')
                    ->has('tickets.data', 1);

                $initialSignature = $page->toArray()['props']['pollSignature'];
            });

        $this->assertNotEmpty($initialSignature);

        // Poll immediately with unchanged DB returns the exact same signature.
        $poll1 = $this->actingAs($this->operatorA, 'admin')
            ->getJson(route('admin.tiket.poll', ['tab' => 'masuk']))
            ->assertOk()
            ->assertJsonPath('signature', $initialSignature)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('tab_counts.masuk', 1)
            ->assertJsonPath('latest_ticket_id', $ticket1->id);

        // Ticket created in another unit must NOT alter operatorA's signature.
        Ticket::create([
            'user_id' => $this->requester->id,
            'unit_id' => $this->unitB->id,
            'sub_unit_id' => $this->subUnitB->id,
            'form_data' => ['1' => 'Tiket Unit Keuangan'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);

        $this->actingAs($this->operatorA, 'admin')
            ->getJson(route('admin.tiket.poll', ['tab' => 'masuk']))
            ->assertOk()
            ->assertJsonPath('signature', $initialSignature)
            ->assertJsonPath('total', 1);

        // New ticket in operatorA's unit changes signature & latest_ticket_id.
        $ticket2 = Ticket::create([
            'user_id' => $this->requester->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket baru masuk IT'],
            'status' => 'open',
            'priority' => 'Tinggi',
            'source' => 'mobile',
        ]);

        $poll2 = $this->actingAs($this->operatorA, 'admin')
            ->getJson(route('admin.tiket.poll', ['tab' => 'masuk']))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('tab_counts.masuk', 2)
            ->assertJsonPath('latest_ticket_id', $ticket2->id);

        $signatureAfterCreate = $poll2->json('signature');
        $this->assertNotSame($initialSignature, $signatureAfterCreate);

        // Updating status / assignment changes signature again.
        $ticket2->update([
            'status' => 'on_proses',
            'assigned_admin_id' => $this->operatorA->id,
        ]);

        $poll3 = $this->actingAs($this->operatorA, 'admin')
            ->getJson(route('admin.tiket.poll', ['tab' => 'masuk']))
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->assertNotSame($signatureAfterCreate, $poll3->json('signature'));

        // Inertia partial reload returns only requested dynamic props (lazy props skipped).
        $version = $this->actingAs($this->operatorA, 'admin')
            ->get(route('admin.tiket.index', ['tab' => 'masuk']))
            ->inertiaPage()['version'];

        $this->actingAs($this->operatorA, 'admin')
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => (string) $version,
                'X-Inertia-Partial-Component' => 'Admin/Tiketing/Index',
                'X-Inertia-Partial-Data' => 'tickets,tabCounts,pollSignature',
            ])
            ->get(route('admin.tiket.index', ['tab' => 'masuk']))
            ->assertOk()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'Admin/Tiketing/Index')
            ->assertJsonCount(2, 'props.tickets.data')
            ->assertJsonPath('props.pollSignature', $poll3->json('signature'))
            ->assertJsonMissingPath('props.units')
            ->assertJsonMissingPath('props.operators');
    }

    public function test_user_poll_matches_riwayat_signature_supports_dual_account_and_isolates_others(): void
    {
        $ticket1 = Ticket::create([
            'user_id' => $this->requester->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket user awal'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);
        Ticket::whereKey($ticket1->id)->update(['created_at' => now()->subMinutes(5)]);

        $initialSignature = null;

        $this->actingAs($this->requester, 'web')
            ->get(route('tiket.riwayat', ['tab' => 'semua']))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$initialSignature): void {
                $page->component('User/Tiket/Riwayat')
                    ->has('pollSignature')
                    ->has('tickets.data', 1);

                $initialSignature = $page->toArray()['props']['pollSignature'];
            });

        $this->assertNotEmpty($initialSignature);

        $this->actingAs($this->requester, 'web')
            ->getJson(route('tiket.riwayat.poll', ['tab' => 'semua']))
            ->assertOk()
            ->assertJsonPath('signature', $initialSignature)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('tab_counts.semua', 1)
            ->assertJsonPath('latest_ticket_id', $ticket1->id);

        // Ticket owned by another user does not affect requester's signature.
        Ticket::create([
            'user_id' => $this->otherUser->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket user lain'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);

        $this->actingAs($this->requester, 'web')
            ->getJson(route('tiket.riwayat.poll', ['tab' => 'semua']))
            ->assertOk()
            ->assertJsonPath('signature', $initialSignature)
            ->assertJsonPath('total', 1);

        // Dual-account ticket created via admin with matching email appears for requester.
        $dualAdmin = Admin::factory()->create([
            'username' => 'admin_dual_list',
            'email' => $this->requester->email,
        ]);

        $dualTicket = Ticket::create([
            'user_id' => null,
            'created_by_admin_id' => $dualAdmin->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket akun ganda'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);

        $pollAfterDual = $this->actingAs($this->requester, 'web')
            ->getJson(route('tiket.riwayat.poll', ['tab' => 'semua']))
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('tab_counts.semua', 2)
            ->assertJsonPath('latest_ticket_id', $dualTicket->id);

        $this->assertNotSame($initialSignature, $pollAfterDual->json('signature'));

        // Updating ticket status changes user's signature.
        $ticket1->update(['status' => 'solve']);

        $pollAfterStatus = $this->actingAs($this->requester, 'web')
            ->getJson(route('tiket.riwayat.poll', ['tab' => 'semua']))
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->assertNotSame($pollAfterDual->json('signature'), $pollAfterStatus->json('signature'));
    }

    public function test_admin_tickets_channel_auth_allows_admins_and_forbids_web_users_or_guests(): void
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher' => [
                'driver' => 'pusher',
                'key' => 'test-key',
                'secret' => 'test-secret',
                'app_id' => 'test-app',
                'options' => ['cluster' => 'mt1', 'useTLS' => false],
            ],
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        // Guest rejected
        $this->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-admin.tickets',
        ])->assertForbidden();

        // Plain web user rejected
        $this->actingAs($this->requester, 'web')
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-admin.tickets',
            ])->assertForbidden();

        auth('web')->logout();

        // Admin allowed
        $this->actingAs($this->operatorA, 'admin')
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-admin.tickets',
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        // Dual-guard browser session (web + admin) allowed
        $this->actingAs($this->otherUser, 'web')
            ->actingAs($this->operatorA, 'admin')
            ->post('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-admin.tickets',
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_ticket_list_updated_broadcasts_when_active_and_skips_when_driver_is_null(): void
    {
        // cPanel mode (`null`): never dispatches broadcast
        config(['broadcasting.default' => 'null']);
        Broadcast::forgetDrivers();

        $skippedEvents = [];
        Event::listen(TicketListUpdated::class, function (TicketListUpdated $event) use (&$skippedEvents): void {
            $skippedEvents[] = $event;
        });

        $silentTicket = Ticket::create([
            'user_id' => $this->requester->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket cPanel'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);
        $silentTicket->update(['status' => 'on_proses']);

        $this->assertCount(0, $skippedEvents);

        // Active Reverb mode: broadcasts lightweight signal without PII
        config(['broadcasting.default' => 'reverb']);
        Broadcast::extend('reverb', fn () => new NullBroadcaster);
        Broadcast::purge('reverb');

        $captured = [];
        Event::listen(TicketListUpdated::class, function (TicketListUpdated $event) use (&$captured): void {
            $captured[] = [
                'reason' => $event->broadcastWith()['reason'] ?? null,
                'channels' => array_map(fn ($ch) => $ch->name, $event->broadcastOn()),
                'as' => $event->broadcastAs(),
            ];
        });

        $liveTicket = Ticket::create([
            'user_id' => $this->requester->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['1' => 'Tiket Reverb'],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'web',
        ]);

        $liveTicket->update(['status' => 'on_proses']);

        $this->assertCount(2, $captured);
        $this->assertSame('TicketListUpdated', $captured[0]['as']);
        $this->assertSame('created', $captured[0]['reason']);
        $this->assertContains('private-admin.tickets', $captured[0]['channels']);
        $this->assertContains("private-App.Models.User.{$this->requester->id}", $captured[0]['channels']);
        $this->assertSame('updated', $captured[1]['reason']);
    }
}
