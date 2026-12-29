<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Models\CleaningSchedule;
use App\Models\CleaningTask;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CleaningApiAccessTest extends TestCase
{
    use RefreshDatabase;

    private CleaningArea $area;

    private CleaningSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:00:00', 'Asia/Jakarta'));

        $this->area = CleaningArea::create(['name' => 'Lobby']);
        $this->schedule = CleaningSchedule::create([
            'cleaning_area_id' => $this->area->id,
            'title' => 'Pagi',
            'frequency' => 'daily',
            'start_time' => '07:00:00',
            'deadline_time' => '09:00:00',
        ]);
        foreach ([1, 2] as $i) {
            $task = CleaningTask::create(['name' => "Tugas {$i}"]);
            $this->schedule->scheduleTasks()->create(['cleaning_task_id' => $task->id, 'sort_order' => $i]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function adminWithRole(string $role): Admin
    {
        $admin = Admin::factory()->create();
        \Spatie\Permission\Models\Role::findOrCreate($role, 'admin');
        $admin->assignRole($role);

        return $admin;
    }

    private function as(Admin|User $actor): self
    {
        Auth::forgetGuards();

        return $this->actingAs($actor, 'sanctum');
    }

    private function webp(): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagewebp($image);

        return UploadedFile::fake()->createWithContent('foto.webp', ob_get_clean());
    }

    private function submitBody(array $extra = []): array
    {
        return $extra + [
            'cleaning_area_id' => $this->area->id,
            'cleaning_schedule_id' => $this->schedule->id,
            'scheduled_date' => '2026-12-22',
            'client_submission_id' => 'sub-'.uniqid(),
            'is_offline_submission' => 0,
            'items' => json_encode($this->schedule->scheduleTasks->map(fn ($st) => [
                'cleaning_task_id' => $st->cleaning_task_id,
                'is_checked' => true,
                'checked_at' => '2026-12-22 07:59:30',
            ])->all()),
        ];
    }

    public function test_guest_and_regular_user_get_403_on_every_endpoint(): void
    {
        $calls = [
            ['postJson', '/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token]],
            ['postJson', '/api/admin/cleaning/submit', []],
            ['getJson', '/api/admin/cleaning/my-today', []],
            ['getJson', '/api/admin/cleaning/monitor', []],
            ['getJson', '/api/admin/cleaning/attachments/1', []],
        ];

        foreach ($calls as [$method, $url, $body]) {
            Auth::forgetGuards();
            $method === 'getJson' ? $this->getJson($url)->assertForbidden() : $this->postJson($url, $body)->assertForbidden();

            $this->as(User::factory()->create());
            $method === 'getJson' ? $this->getJson($url)->assertForbidden() : $this->postJson($url, $body)->assertForbidden();
        }
    }

    public function test_non_ob_admin_only_gets_readonly_scan(): void
    {
        $admin = $this->adminWithRole('Operator');

        $this->as($admin)->postJson('/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token])
            ->assertOk()
            ->assertJsonPath('data.mode', 'readonly')
            ->assertJsonPath('data.can_submit', false)
            ->assertJsonPath('data.area.name', 'Lobby');

        $this->as($admin)->postJson('/api/admin/cleaning/submit', $this->submitBody())->assertForbidden();
        $this->as($admin)->getJson('/api/admin/cleaning/my-today')->assertForbidden();
        $this->as($admin)->getJson('/api/admin/cleaning/monitor')->assertForbidden();
        $this->assertSame(0, CleaningLog::count());
    }

    public function test_scan_rejects_sequential_integer_id(): void
    {
        $this->as($this->adminWithRole('ob'))
            ->postJson('/api/admin/cleaning/scan', ['qr_token' => (string) $this->area->id])
            ->assertStatus(422);
    }

    public function test_ob_full_flow_scan_submit_and_own_attachment(): void
    {
        $ob = $this->adminWithRole('ob');

        $this->as($ob)->postJson('/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token])
            ->assertOk()
            ->assertJsonPath('data.mode', 'checklist')
            ->assertJsonPath('data.selected_schedule.max_photos', 2)
            ->assertJsonPath('data.active_log.scanned_at', '2026-12-22 08:00:00');

        Carbon::setTestNow(Carbon::parse('2026-12-22 08:12:30', 'Asia/Jakarta'));

        $response = $this->as($ob)->post('/api/admin/cleaning/submit', $this->submitBody(['photos' => [$this->webp()]]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed_on_time')
            ->assertJsonPath('data.duration_seconds', 750)
            ->assertJsonPath('data.completed_at', '2026-12-22 08:12:30')
            ->assertJsonPath('data.photos_count', 1);

        $attachmentId = $response->json('data.attachments.0.id');

        $this->as($ob)->get("/api/admin/cleaning/attachments/{$attachmentId}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->as($ob)->getJson('/api/admin/cleaning/my-today')
            ->assertOk()
            ->assertJsonPath('data.summary.completed_on_time', 1);

        $this->as($ob)->getJson('/api/admin/cleaning/monitor')->assertForbidden();

        $this->as($this->adminWithRole('ob'))->get("/api/admin/cleaning/attachments/{$attachmentId}")->assertForbidden();
    }

    public function test_submit_rejects_more_photos_than_tasks_but_accepts_zero(): void
    {
        $ob = $this->adminWithRole('ob');

        $this->as($ob)->post('/api/admin/cleaning/submit', $this->submitBody([
            'photos' => [$this->webp(), $this->webp(), $this->webp()],
        ]), ['Accept' => 'application/json'])->assertStatus(422);

        $this->as($ob)->post('/api/admin/cleaning/submit', $this->submitBody(), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.photos_count', 0);
    }

    public function test_submit_rejects_non_webp_avif_upload(): void
    {
        $this->as($this->adminWithRole('ob'))->post('/api/admin/cleaning/submit', $this->submitBody([
            'photos' => [UploadedFile::fake()->image('x.jpg')],
        ]), ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_ob_report_and_superadmin_can_monitor_but_not_submit(): void
    {
        foreach (['ob_report', 'superadmin'] as $role) {
            $actor = $this->adminWithRole($role);

            $this->as($actor)->getJson('/api/admin/cleaning/monitor?date=2026-12-22')->assertOk()->assertJsonStructure(['data' => ['summary', 'items']]);
            $this->as($actor)->postJson('/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token])->assertJsonPath('data.mode', 'readonly');
            $this->as($actor)->post('/api/admin/cleaning/submit', $this->submitBody(), ['Accept' => 'application/json'])->assertForbidden();
        }
    }

    public function test_reporter_can_open_any_attachment(): void
    {
        $ob = $this->adminWithRole('ob');
        $id = $this->as($ob)->post('/api/admin/cleaning/submit', $this->submitBody(['photos' => [$this->webp()]]), ['Accept' => 'application/json'])
            ->json('data.attachments.0.id');

        $this->as($this->adminWithRole('ob_report'))->get("/api/admin/cleaning/attachments/{$id}")->assertOk();
        $this->as($this->adminWithRole('Operator'))->get("/api/admin/cleaning/attachments/{$id}")->assertForbidden();
    }

    public function test_regular_operator_with_checklist_permission_can_scan_and_submit(): void
    {
        $gaAdmin = $this->adminWithRole('operator');
        $gaAdmin->givePermissionTo('akses-checklist-kebersihan');

        $this->as($gaAdmin)->postJson('/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token])
            ->assertOk()
            ->assertJsonPath('data.mode', 'checklist')
            ->assertJsonPath('data.can_submit', true);

        $this->as($gaAdmin)->post('/api/admin/cleaning/submit', $this->submitBody(), ['Accept' => 'application/json'])
            ->assertCreated();

        $this->as($gaAdmin)->getJson('/api/admin/cleaning/my-today')->assertOk();
        $this->as($gaAdmin)->getJson('/api/admin/cleaning/monitor')->assertForbidden();
    }

    public function test_superadmin_stays_readonly_unless_granted_checklist_permission(): void
    {
        $super = $this->adminWithRole('superadmin');
        $this->assertFalse($super->canChecklistCleaning());

        $this->as($super)->postJson('/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token])
            ->assertOk()
            ->assertJsonPath('data.mode', 'readonly');

        $this->as($super)->post('/api/admin/cleaning/submit', $this->submitBody(), ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_ga_operator_with_checklist_permission_can_approve_and_process_ga_tickets(): void
    {
        $unit = \App\Models\Unit::create(['nama_unit' => 'GA', 'aktif' => true]);
        $subUnit = \App\Models\SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Perbaikan & Perawatan',
            'aktif' => true,
        ]);

        $gaOb = $this->adminWithRole('operator');
        $gaOb->units()->sync([$unit->id]);
        $gaOb->subUnits()->sync([$subUnit->id]);
        $gaOb->givePermissionTo('akses-checklist-kebersihan');

        $requester = User::factory()->create();
        $ticket = \App\Models\Ticket::create([
            'user_id' => $requester->id,
            'unit_id' => $unit->id,
            'sub_unit_id' => $subUnit->id,
            'form_data' => [],
            'status' => 'open',
            'priority' => 'Sedang',
            'source' => 'mobile',
        ]);

        $this->as($gaOb)->getJson('/api/tickets?tab=masuk')
            ->assertOk()
            ->assertJsonFragment(['id' => $ticket->formatted_id]);

        $this->as($gaOb)->getJson("/api/tickets/{$ticket->id}")
            ->assertOk();

        // Setujui / proses tiket (open -> on_proses) dan selesaikan (on_proses -> solve)
        $this->as($gaOb)->postJson("/api/tickets/{$ticket->id}/status", [
            'status' => 'on_proses',
            'catatan' => 'Disetujui dan sedang diproses tim GA.',
        ])->assertOk();
        $this->assertSame('on_proses', $ticket->fresh()->status);

        $this->as($gaOb)->postJson("/api/tickets/{$ticket->id}/status", [
            'status' => 'solve',
            'catatan' => 'Selesai diperbaiki.',
        ])->assertOk();
        $this->assertSame('solve', $ticket->fresh()->status);

        // Tetap bisa scan & submit checklist kebersihan OB
        $this->as($gaOb)->postJson('/api/admin/cleaning/scan', ['qr_token' => $this->area->qr_token])
            ->assertOk()
            ->assertJsonPath('data.mode', 'checklist')
            ->assertJsonPath('data.can_submit', true);
    }
}
