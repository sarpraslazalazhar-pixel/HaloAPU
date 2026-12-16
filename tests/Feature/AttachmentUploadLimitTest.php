<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\FormField;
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
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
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
        Storage::fake('attachments');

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
        Storage::fake('attachments');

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

    /**
     * Create a real disk-backed UploadedFile with actual file bytes so PHP finfo
     * runs identically to real HTTP uploads (no fake MIME override).
     *
     * @param  list<string>  $cleanupPaths
     */
    private function realUploadedFile(string $originalName, string $content, array &$cleanupPaths): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl_');
        file_put_contents($path, $content);
        $cleanupPaths[] = $path;

        return new UploadedFile($path, $originalName, null, null, true);
    }

    /**
     * Create a real ZIP-backed OOXML file (.docx/.xlsx/.pptx) whose finfo MIME is application/zip.
     *
     * @param  list<string>  $cleanupPaths
     */
    private function realZipOfficeUpload(string $originalName, array &$cleanupPaths): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ooxml_');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->close();
        $cleanupPaths[] = $path;

        return new UploadedFile($path, $originalName, null, null, true);
    }

    public function test_mobile_api_accepts_pdf_word_excel_pptx_and_real_ooxml_zip_containers(): void
    {
        Storage::fake('attachments');
        Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);

        $user = User::factory()->create();
        $admin = Admin::factory()->create(['username' => 'operator_mobile_docs']);
        $admin->assignRole('Operator');

        $unit = Unit::create(['nama_unit' => 'Layanan Dokumen', 'deskripsi' => 'Unit', 'aktif' => true]);
        $admin->units()->attach($unit->id);

        $subUnit = SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Peminjaman & Berkas',
            'deskripsi' => 'Layanan',
            'aktif' => true,
            'is_revision_enabled' => true,
            'wajib_kembali' => true,
        ]);

        $textField = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Judul',
            'tipe_field' => 'teks_pendek',
            'wajib' => true,
            'urutan' => 1,
        ]);

        $uploadField = FormField::create([
            'sub_unit_id' => $subUnit->id,
            'label' => 'Dokumen',
            'tipe_field' => 'upload_file',
            'wajib' => false,
            'urutan' => 2,
        ]);

        $cleanupPaths = [];
        try {
            $ole2Header = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 64);

            // 1. Mobile ticket creation with real PDF, OOXML DOCX (finfo=application/zip), XLSX, PPTX
            Sanctum::actingAs($user, ['*']);
            $createRes = $this->post('/api/tickets', [
                'sub_unit_id' => $subUnit->id,
                'form_data' => json_encode([(string) $textField->id => 'Pengajuan dokumen']),
                'attachments' => [
                    $uploadField->id => [
                        $this->realUploadedFile('surat.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF", $cleanupPaths),
                        $this->realZipOfficeUpload('proposal.docx', $cleanupPaths),
                        $this->realZipOfficeUpload('anggaran.xlsx', $cleanupPaths),
                        $this->realZipOfficeUpload('presentasi.pptx', $cleanupPaths),
                    ],
                ],
            ], ['Accept' => 'application/json']);

            $createRes->assertCreated();
            $ticketId = (string) $createRes->json('data.id');

            // Verify GET /api/tickets/{id} reports real document mimeType (never image/jpeg)
            $detailRes = $this->getJson("/api/tickets/{$ticketId}")->assertOk();
            $detailAttachments = $detailRes->json('data.attachments');
            $this->assertCount(4, $detailAttachments);
            foreach ($detailAttachments as $att) {
                $this->assertNotSame('image/jpeg', $att['mimeType']);
            }

            // 2. Reply ticket with legacy OLE2 .doc, .xls, .ppt
            $this->post("/api/tickets/{$ticketId}/reply", [
                'catatan' => 'Kirim legacy office',
                'attachments' => [
                    $this->realUploadedFile('lama.doc', $ole2Header, $cleanupPaths),
                    $this->realUploadedFile('lama.xls', $ole2Header, $cleanupPaths),
                    $this->realUploadedFile('lama.ppt', $ole2Header, $cleanupPaths),
                ],
            ], ['Accept' => 'application/json'])->assertCreated();

            // 3. Chat API message with .pptx, .rtf, .csv, .zip
            $conversation = Conversation::where('ticket_id', str_replace('-', '', $ticketId))->firstOrFail();
            foreach ([
                $this->realZipOfficeUpload('chat-slide.pptx', $cleanupPaths),
                $this->realUploadedFile('memo.rtf', "{\\rtf1\\ansi Memo layanan\\par}\n", $cleanupPaths),
                $this->realUploadedFile('data.csv', "kolom1,kolom2\n1,2\n", $cleanupPaths),
                $this->realZipOfficeUpload('paket.zip', $cleanupPaths),
            ] as $chatFile) {
                $this->post("/api/conversations/{$conversation->id}/messages", [
                    'body' => 'Kirim '.$chatFile->getClientOriginalName(),
                    'attachment' => $chatFile,
                ], ['Accept' => 'application/json'])->assertCreated();
            }

            // 4. Admin status change -> solve with .pdf + .docx
            Sanctum::actingAs($admin, ['*']);
            $this->post("/api/tickets/{$ticketId}/status", [
                'status' => 'on_proses',
                'catatan' => 'Diproses',
                'general_attachments' => [
                    $this->realZipOfficeUpload('berita-acara.docx', $cleanupPaths),
                ],
            ], ['Accept' => 'application/json'])->assertOk();

            $this->post("/api/tickets/{$ticketId}/status", [
                'status' => 'solve',
                'catatan' => 'Selesai',
                'general_attachments' => [
                    $this->realUploadedFile('hasil.pdf', "%PDF-1.4\n%%EOF", $cleanupPaths),
                ],
            ], ['Accept' => 'application/json'])->assertOk();

            // 5. Handover equipment with .pptx & .pdf
            $this->post("/api/tickets/{$ticketId}/serahkan-alat", [
                'kondisi_serah' => 'baik',
                'catatan_serah' => 'Bukti serah dokumen',
                'lampiran' => [
                    $this->realZipOfficeUpload('panduan.pptx', $cleanupPaths),
                ],
            ], ['Accept' => 'application/json'])->assertOk();

            // 6. Revision request with .xlsx
            Sanctum::actingAs($user, ['*']);
            $this->post("/api/tickets/{$ticketId}/revision", [
                'catatan' => 'Mohon perbaiki sheet 2',
                'attachments' => [
                    $this->realZipOfficeUpload('revisi-tabel.xlsx', $cleanupPaths),
                ],
            ], ['Accept' => 'application/json'])->assertOk();
        } finally {
            foreach ($cleanupPaths as $path) {
                @unlink($path);
            }
        }
    }

    public function test_mobile_api_rejects_disguised_scripts_executables_and_unsupported_extensions(): void
    {
        Storage::fake('attachments');

        $user = User::factory()->create();
        $admin = Admin::factory()->create(['username' => 'operator_sec_docs']);
        [$ticket, $conversation] = $this->createTicketWithConversation($user, $admin);

        Sanctum::actingAs($user, ['*']);

        $cleanupPaths = [];
        try {
            $disguisedPhpAsPdf = $this->realUploadedFile('evil.pdf', "<?php echo 'hack'; ?>", $cleanupPaths);
            $disguisedHtmlAsCsv = $this->realUploadedFile('xss.csv', '<!DOCTYPE html><html><script>alert(1)</script></html>', $cleanupPaths);
            $disguisedTextAsDocx = $this->realUploadedFile('fake.docx', "<?php phpinfo(); ?>", $cleanupPaths);
            $plainTxt = $this->realUploadedFile('catatan.txt', 'Plain text attachment', $cleanupPaths);
            $rawExecutable = $this->realUploadedFile('malware.exe', "MZ\x90\x00\x03\x00\x00\x00", $cleanupPaths);

            foreach ([$disguisedPhpAsPdf, $disguisedHtmlAsCsv, $disguisedTextAsDocx, $plainTxt, $rawExecutable] as $badFile) {
                $replyRes = $this->post("/api/tickets/{$ticket->id}/reply", [
                    'catatan' => 'Coba upload berbahaya',
                    'attachments' => [$badFile],
                ], ['Accept' => 'application/json']);
                $replyRes->assertStatus(422)
                    ->assertJsonValidationErrors('attachments.0');

                $chatRes = $this->post("/api/conversations/{$conversation->id}/messages", [
                    'body' => 'Coba chat berbahaya',
                    'attachment' => $badFile,
                ], ['Accept' => 'application/json']);
                $chatRes->assertStatus(422)
                    ->assertJsonValidationErrors('attachment');
            }
        } finally {
            foreach ($cleanupPaths as $path) {
                @unlink($path);
            }
        }
    }
}
