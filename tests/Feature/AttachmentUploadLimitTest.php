<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use App\Support\UploadValidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttachmentUploadLimitTest extends TestCase
{
    use RefreshDatabase;

    private function createTicketWithConversation(User $user, Admin $admin, string $status = 'open', bool $revisionEnabled = false): array
    {
        $unit = Unit::create(['nama_unit' => 'IT Support', 'deskripsi' => 'Unit IT', 'aktif' => true]);
        $subUnit = SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Perbaikan',
            'deskripsi' => 'Layanan IT',
            'aktif' => true,
            'is_revision_enabled' => $revisionEnabled,
        ]);

        $ticket = Ticket::create([
            'user_id' => $user->id,
            'unit_id' => $unit->id,
            'sub_unit_id' => $subUnit->id,
            'form_data' => ['1' => 'Kendala aplikasi'],
            'status' => $status,
            'priority' => 'Sedang',
            'source' => 'web',
            'assigned_admin_id' => $admin->id,
        ]);

        $conversation = Conversation::create([
            'type' => 'ticket',
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'last_message_at' => now(),
        ]);

        return [$ticket, $conversation];
    }

    public function test_upload_file_2_91mb_succeeds_across_chat_and_ticket_replies(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $admin = Admin::factory()->create(['username' => 'operator_upload']);
        [$ticket, $conversation] = $this->createTicketWithConversation($user, $admin);

        // 2.91 MB = ~2980 KB (under 3072 KB = 3 MB)
        $userChatFile = UploadedFile::fake()->create('lampiran-user-291.pdf', 2980, 'application/pdf');
        $this->actingAs($user)
            ->post(route('chat.messages.store', $conversation->id), [
                'body' => 'Kirim file 2.91 MB dari chat user',
                'attachment' => $userChatFile,
            ])
            ->assertOk();

        $adminChatFile = UploadedFile::fake()->create('lampiran-admin-291.pdf', 2980, 'application/pdf');
        $this->actingAs($admin, 'admin')
            ->post(route('admin.chat.messages.store', $conversation->id), [
                'body' => 'Kirim file 2.91 MB dari chat admin',
                'attachment' => $adminChatFile,
            ])
            ->assertOk();

        $userReplyFile = UploadedFile::fake()->create('balasan-user-291.pdf', 2980, 'application/pdf');
        $this->actingAs($user)
            ->post(route('tiket.reply', $ticket->id), [
                'catatan' => 'Balasan user dengan file 2.91 MB',
                'general_attachments' => [$userReplyFile],
            ])
            ->assertSessionHasNoErrors();

        $adminReplyFile = UploadedFile::fake()->create('balasan-admin-291.pdf', 2980, 'application/pdf');
        $this->actingAs($admin, 'admin')
            ->post(route('admin.tiket.reply', $ticket->id), [
                'catatan' => 'Balasan admin dengan file 2.91 MB',
                'general_attachments' => [$adminReplyFile],
            ])
            ->assertSessionHasNoErrors();

        [$solvedTicket] = $this->createTicketWithConversation($user, $admin, 'solve', true);
        $revisionFile = UploadedFile::fake()->create('revisi-291.webp', 2980, 'image/webp');
        $this->actingAs($user)
            ->post(route('tiket.request-revision', $solvedTicket->id), [
                'catatan' => 'Mohon revisi bagian lampiran ini',
                'general_attachments' => [$revisionFile],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('chat_attachments', ['file_name' => 'lampiran-user-291.pdf']);
        $this->assertDatabaseHas('chat_attachments', ['file_name' => 'lampiran-admin-291.pdf']);
        $this->assertDatabaseHas('ticket_attachments', ['original_name' => 'balasan-user-291.pdf']);
        $this->assertDatabaseHas('ticket_attachments', ['original_name' => 'balasan-admin-291.pdf']);
        $this->assertDatabaseHas('ticket_attachments', ['original_name' => 'revisi-291.webp']);
    }

    public function test_upload_over_3mb_returns_indonesian_size_error(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $admin = Admin::factory()->create(['username' => 'operator_limit']);
        [$ticket, $conversation] = $this->createTicketWithConversation($user, $admin);

        $chatTooLarge = UploadedFile::fake()->create('kebesaran-chat.pdf', 3100, 'application/pdf');
        $chatResponse = $this->actingAs($user)
            ->post(route('chat.messages.store', $conversation->id), [
                'body' => 'File terlalu besar',
                'attachment' => $chatTooLarge,
            ]);
        $chatResponse->assertSessionHasErrors('attachment');
        $this->assertStringContainsString('maksimal 3 MB', session('errors')->first('attachment'));

        $replyTooLarge = UploadedFile::fake()->create('kebesaran-reply.pdf', 3100, 'application/pdf');
        $replyResponse = $this->actingAs($user)
            ->post(route('tiket.reply', $ticket->id), [
                'catatan' => 'File reply terlalu besar',
                'general_attachments' => [$replyTooLarge],
            ]);
        $replyResponse->assertSessionHasErrors('general_attachments.0');
        $this->assertStringContainsString('maksimal 3 MB', session('errors')->first('general_attachments.0'));
    }

    public function test_php_ini_size_upload_error_returns_indonesian_message_instead_of_english_failed_to_upload(): void
    {
        $user = User::factory()->create();
        $admin = Admin::factory()->create(['username' => 'operator_ini']);
        [$ticket, $conversation] = $this->createTicketWithConversation($user, $admin);

        $tmpFile = tempnam(sys_get_temp_dir(), 'ini_err_');
        file_put_contents($tmpFile, 'dummy');

        try {
            $failedChatUpload = new UploadedFile($tmpFile, 'gagal-ini.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
            $chatResponse = $this->actingAs($user)
                ->post(route('chat.messages.store', $conversation->id), [
                    'body' => 'Test ini error',
                    'attachment' => $failedChatUpload,
                ]);
            $chatResponse->assertSessionHasErrors('attachment');
            $chatError = session('errors')->first('attachment');
            $this->assertStringNotContainsString('failed to upload', strtolower($chatError));
            $this->assertStringContainsString('gagal diunggah', strtolower($chatError));

            $failedReplyUpload = new UploadedFile($tmpFile, 'gagal-reply-ini.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
            $replyResponse = $this->actingAs($user)
                ->post(route('tiket.reply', $ticket->id), [
                    'catatan' => 'Test reply ini error',
                    'general_attachments' => [$failedReplyUpload],
                ]);
            $replyResponse->assertSessionHasErrors('general_attachments.0');
            $replyError = session('errors')->first('general_attachments.0');
            $this->assertStringNotContainsString('failed to upload', strtolower($replyError));
            $this->assertStringContainsString('gagal diunggah', strtolower($replyError));
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_upload_validation_helper_parses_ini_sizes_and_builds_cpanel_hint(): void
    {
        $this->assertSame(2 * 1024 * 1024, UploadValidation::parseIniBytes('2M'));
        $this->assertSame(10 * 1024 * 1024, UploadValidation::parseIniBytes('10M'));
        $this->assertSame(20 * 1024 * 1024, UploadValidation::parseIniBytes('20M'));
        $this->assertSame(512 * 1024, UploadValidation::parseIniBytes('512K'));
        $this->assertSame(1024 * 1024 * 1024, UploadValidation::parseIniBytes('1G'));
        $this->assertSame(PHP_INT_MAX, UploadValidation::parseIniBytes('-1'));

        $msg = UploadValidation::uploadedFailureMessage(3, '2M');
        $this->assertStringContainsString('upload_max_filesize = 2M', $msg);
        $this->assertStringContainsString('MultiPHP INI Editor', $msg);
    }

    public function test_post_too_large_exception_renders_friendly_responses(): void
    {
        Route::post('/__test/post-too-large', function () {
            throw new PostTooLargeException('Post data too large');
        });

        $jsonRes = $this->postJson('/__test/post-too-large');
        $jsonRes->assertStatus(413)
            ->assertJsonStructure(['error', 'message']);
        $this->assertStringContainsString('post_max_size', $jsonRes->json('error'));

        $webRes = $this->from('/login')->post('/__test/post-too-large');
        $webRes->assertRedirect('/login')
            ->assertSessionHasErrors(['attachment', 'general_attachments'])
            ->assertSessionHas('error');

        $inertiaRes = $this->from('/login')
            ->withHeader('X-Inertia', 'true')
            ->post('/__test/post-too-large');
        $inertiaRes->assertRedirect('/login')
            ->assertSessionHasErrors(['attachment', 'general_attachments'])
            ->assertSessionHas('error');

        $postMaxIni = ini_get('post_max_size');
        $postMaxBytes = UploadValidation::parseIniBytes($postMaxIni !== false ? $postMaxIni : null);
        if ($postMaxBytes < PHP_INT_MAX) {
            $user = User::factory()->create();
            $admin = Admin::factory()->create(['username' => 'operator_post_size']);
            [$ticket] = $this->createTicketWithConversation($user, $admin);

            $realMiddlewareRes = $this->actingAs($user)
                ->from(route('tiket.show', $ticket->id))
                ->withServerVariables(['CONTENT_LENGTH' => (string) ($postMaxBytes + 1)])
                ->post(route('tiket.reply', $ticket->id), []);

            $realMiddlewareRes->assertRedirect(route('tiket.show', $ticket->id))
                ->assertSessionHasErrors(['attachment', 'general_attachments'])
                ->assertSessionHas('error');
        }
    }

    public function test_cpanel_user_ini_files_raise_upload_and_post_limits(): void
    {
        foreach ([base_path('public/.user.ini'), base_path('.user.ini')] as $iniPath) {
            $this->assertFileExists($iniPath);
            $content = file_get_contents($iniPath);
            $this->assertNotFalse($content);
            $this->assertStringContainsString('upload_max_filesize = 10M', $content);
            $this->assertStringContainsString('post_max_size = 20M', $content);
        }
    }
}
