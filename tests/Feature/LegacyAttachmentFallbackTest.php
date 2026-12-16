<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ChatAttachment;
use App\Models\Conversation;
use App\Models\FormField;
use App\Models\Message;
use App\Models\SubUnit;
use App\Models\SystemConfig;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocumentContentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LegacyAttachmentFallbackTest extends TestCase
{
    use RefreshDatabase;

    private const PNG_1X1_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private Unit $unitA;

    private Unit $unitB;

    private SubUnit $subUnitA;

    private User $owner;

    private User $otherUser;

    private Admin $authorizedAdmin;

    private Admin $unauthorizedAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('attachments');

        Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);

        $this->unitA = Unit::create(['nama_unit' => 'Unit IT', 'aktif' => true]);
        $this->unitB = Unit::create(['nama_unit' => 'Unit Sarpras', 'aktif' => true]);

        $this->subUnitA = SubUnit::create([
            'unit_id' => $this->unitA->id,
            'nama_layanan' => 'Layanan Jaringan',
            'aktif' => true,
        ]);

        $this->owner = User::factory()->create(['username' => 'legacy_owner']);
        $this->otherUser = User::factory()->create(['username' => 'legacy_outsider']);

        $this->authorizedAdmin = Admin::create([
            'username' => 'admin_unit_a',
            'name' => 'Admin Unit A',
            'email' => 'admin_unit_a@test.com',
            'password' => bcrypt('password'),
        ]);
        $this->authorizedAdmin->assignRole('Operator');
        $this->authorizedAdmin->units()->attach($this->unitA->id);

        $this->unauthorizedAdmin = Admin::create([
            'username' => 'admin_unit_b',
            'name' => 'Admin Unit B',
            'email' => 'admin_unit_b@test.com',
            'password' => bcrypt('password'),
        ]);
        $this->unauthorizedAdmin->assignRole('Operator');
        $this->unauthorizedAdmin->units()->attach($this->unitB->id);
    }

    public function test_ticket_legacy_attachments_on_public_disk_are_accessible_only_when_authorized(): void
    {
        $ticket = Ticket::create([
            'user_id' => $this->owner->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['judul' => 'Tiket Lama'],
            'status' => 'solve',
            'priority' => 'Sedang',
        ]);

        $imagePath = "ticket-attachments/{$ticket->id}/legacy-photo.png";
        $csvPath = "ticket-attachments/{$ticket->id}/legacy-data.csv";
        $pngBinary = base64_decode(self::PNG_1X1_BASE64, true);
        $this->assertNotFalse($pngBinary);

        Storage::disk('public')->put($imagePath, $pngBinary);
        Storage::disk('public')->put($csvPath, "Nama,Nilai\nBudi,100\n");

        Storage::disk('attachments')->assertMissing($imagePath);
        Storage::disk('attachments')->assertMissing($csvPath);

        $imageAttachment = TicketAttachment::create([
            'ticket_id' => $ticket->id,
            'file_path' => $imagePath,
            'original_name' => 'Screenshot 2026-12-16 163914.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($pngBinary),
            'wajib' => false,
        ]);

        $csvAttachment = TicketAttachment::create([
            'ticket_id' => $ticket->id,
            'file_path' => $csvPath,
            'original_name' => 'rekap.csv',
            'mime_type' => 'text/csv',
            'file_size' => 22,
            'wajib' => false,
        ]);

        // Authorized ticket owner: view, download, preview
        $this->actingAs($this->owner, 'web')
            ->get(route('tiket.view', $imageAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->owner, 'web')
            ->get(route('tiket.download', $imageAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->owner, 'web')
            ->getJson(route('tiket.preview', $csvAttachment))
            ->assertOk()
            ->assertJsonStructure(['sheets']);

        auth()->forgetGuards();

        // Authorized unit admin: view, download, preview
        $this->actingAs($this->authorizedAdmin, 'admin')
            ->get(route('admin.tiket.view', $imageAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->authorizedAdmin, 'admin')
            ->get(route('admin.tiket.download', $imageAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->authorizedAdmin, 'admin')
            ->getJson(route('admin.tiket.preview', $csvAttachment))
            ->assertOk()
            ->assertJsonStructure(['sheets']);

        auth()->forgetGuards();

        // Mobile API: /api/attachments/serve?path=... (owner & unit admin succeed)
        $servePath = '/api/attachments/serve?'.http_build_query(['path' => $imagePath]);
        $this->actingAs($this->owner, 'sanctum')
            ->get($servePath)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        auth()->forgetGuards();

        $this->actingAs($this->authorizedAdmin, 'sanctum')
            ->get($servePath)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        auth()->forgetGuards();

        // Unauthorized actors must still receive 403 even though the file exists on public disk
        $this->actingAs($this->otherUser, 'web')
            ->get(route('tiket.view', $imageAttachment))
            ->assertForbidden();
        $this->actingAs($this->otherUser, 'web')
            ->get(route('tiket.download', $imageAttachment))
            ->assertForbidden();
        $this->actingAs($this->otherUser, 'web')
            ->getJson(route('tiket.preview', $csvAttachment))
            ->assertForbidden();

        auth()->forgetGuards();

        $this->actingAs($this->unauthorizedAdmin, 'admin')
            ->get(route('admin.tiket.view', $imageAttachment))
            ->assertForbidden();
        $this->actingAs($this->unauthorizedAdmin, 'admin')
            ->get(route('admin.tiket.download', $imageAttachment))
            ->assertForbidden();
        $this->actingAs($this->unauthorizedAdmin, 'admin')
            ->getJson(route('admin.tiket.preview', $csvAttachment))
            ->assertForbidden();

        auth()->forgetGuards();

        $this->actingAs($this->otherUser, 'sanctum')
            ->getJson($servePath)
            ->assertForbidden();

        auth()->forgetGuards();

        $this->actingAs($this->unauthorizedAdmin, 'sanctum')
            ->getJson($servePath)
            ->assertForbidden();

        auth()->forgetGuards();

        // Direct public /storage access remains blocked
        $publicDirectResponse = $this->get('/storage/'.$imagePath);
        $this->assertContains($publicDirectResponse->status(), [403, 404]);
    }

    public function test_chat_legacy_attachments_on_public_disk_are_accessible_only_to_participants(): void
    {
        $ticket = Ticket::create([
            'user_id' => $this->owner->id,
            'unit_id' => $this->unitA->id,
            'sub_unit_id' => $this->subUnitA->id,
            'form_data' => ['judul' => 'Chat Lama'],
            'status' => 'open',
            'priority' => 'Sedang',
        ]);

        $conversation = Conversation::create([
            'type' => 'ticket',
            'ticket_id' => $ticket->id,
            'user_id' => $this->owner->id,
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => User::class,
            'sender_id' => $this->owner->id,
            'ticket_id' => $ticket->id,
            'body' => 'Lampiran chat lama',
        ]);

        $chatFilePath = 'chat_attachments/legacy-chat-image.png';
        $pngBinary = base64_decode(self::PNG_1X1_BASE64, true);
        $this->assertNotFalse($pngBinary);

        Storage::disk('public')->put($chatFilePath, $pngBinary);
        Storage::disk('attachments')->assertMissing($chatFilePath);

        $chatAttachment = ChatAttachment::create([
            'message_id' => $message->id,
            'file_name' => 'legacy-chat-image.png',
            'file_path' => $chatFilePath,
            'file_type' => 'image/png',
            'file_size' => strlen($pngBinary),
        ]);

        // Authorized user (web): view & download
        $this->actingAs($this->owner, 'web')
            ->get(route('chat.view', $chatAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->owner, 'web')
            ->get(route('chat.download', $chatAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        auth()->forgetGuards();

        // Authorized admin (admin): view & download
        $this->actingAs($this->authorizedAdmin, 'admin')
            ->get(route('admin.chat.view', $chatAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->authorizedAdmin, 'admin')
            ->get(route('admin.chat.download', $chatAttachment))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        auth()->forgetGuards();

        // Mobile API: GET /api/chat/attachments/{id} & /api/attachments/serve?path=...
        $this->actingAs($this->owner, 'sanctum')
            ->get("/api/chat/attachments/{$chatAttachment->id}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $serveUrl = '/api/attachments/serve?'.http_build_query(['path' => $chatFilePath]);
        $this->actingAs($this->owner, 'sanctum')
            ->get($serveUrl)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        auth()->forgetGuards();

        $this->actingAs($this->authorizedAdmin, 'sanctum')
            ->get("/api/chat/attachments/{$chatAttachment->id}")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        auth()->forgetGuards();

        // Non-participant user & admin stay blocked (403)
        $this->actingAs($this->otherUser, 'web')
            ->get(route('chat.view', $chatAttachment))
            ->assertForbidden();
        $this->actingAs($this->otherUser, 'web')
            ->get(route('chat.download', $chatAttachment))
            ->assertForbidden();

        auth()->forgetGuards();

        $this->actingAs($this->unauthorizedAdmin, 'admin')
            ->get(route('admin.chat.view', $chatAttachment))
            ->assertForbidden();
        $this->actingAs($this->unauthorizedAdmin, 'admin')
            ->get(route('admin.chat.download', $chatAttachment))
            ->assertForbidden();

        auth()->forgetGuards();

        $this->actingAs($this->otherUser, 'sanctum')
            ->getJson("/api/chat/attachments/{$chatAttachment->id}")
            ->assertForbidden();

        auth()->forgetGuards();

        // Direct public /storage access remains blocked
        $publicDirectResponse = $this->get('/storage/'.$chatFilePath);
        $this->assertContains($publicDirectResponse->status(), [403, 404]);
    }

    public function test_sparc_integration_can_stream_legacy_attachment_from_public_disk(): void
    {
        $token = 'legacy-fallback-sparc-token';
        SystemConfig::setValue('sparc_api_token', $token);

        $humasUnit = Unit::create(['nama_unit' => 'Humas', 'aktif' => true]);
        $videoSubUnit = SubUnit::create([
            'unit_id' => $humasUnit->id,
            'nama_layanan' => 'Editing & Produksi Video',
            'aktif' => true,
        ]);
        $field = FormField::create([
            'sub_unit_id' => $videoSubUnit->id,
            'label' => 'Jenis Video',
            'tipe_field' => 'dropdown',
            'wajib' => true,
            'opsi' => ['Reels', 'Profile'],
            'urutan' => 1,
        ]);

        $sparcTicket = Ticket::create([
            'user_id' => $this->owner->id,
            'unit_id' => $humasUnit->id,
            'sub_unit_id' => $videoSubUnit->id,
            'form_data' => [(string) $field->id => 'Reels'],
            'status' => 'open',
            'priority' => 'Sedang',
        ]);

        $path = "ticket-attachments/{$sparcTicket->id}/sparc-legacy.png";
        $pngBinary = base64_decode(self::PNG_1X1_BASE64, true);
        $this->assertNotFalse($pngBinary);

        Storage::disk('public')->put($path, $pngBinary);
        Storage::disk('attachments')->assertMissing($path);

        $attachment = TicketAttachment::create([
            'ticket_id' => $sparcTicket->id,
            'file_path' => $path,
            'original_name' => 'sparc-legacy.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($pngBinary),
            'wajib' => false,
        ]);

        $this->withToken($token)
            ->get(route('sparc.attachments.stream', $attachment->id))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_private_attachments_disk_takes_priority_and_non_legacy_public_prefixes_are_rejected(): void
    {
        $sharedPath = 'ticket-attachments/999/dual-disk.txt';
        Storage::disk('public')->put($sharedPath, 'public-old-version');
        Storage::disk('attachments')->put($sharedPath, 'private-migrated-version');

        $resolved = DocumentContentService::findAttachmentDiskAndPath($sharedPath);
        $this->assertNotNull($resolved);
        $this->assertSame('private-migrated-version', $resolved['disk']->get($resolved['path']));

        Storage::disk('public')->put('avatars/test.png', 'avatar-bytes');
        Storage::disk('public')->put('branding/logo.png', 'branding-bytes');

        $this->assertNull(DocumentContentService::findAttachmentDiskAndPath('avatars/test.png'));
        $this->assertNull(DocumentContentService::findAttachmentDiskAndPath('branding/logo.png'));
        $this->assertNull(DocumentContentService::findAttachmentDiskAndPath('../ticket-attachments/1/escape.png'));
    }
}
