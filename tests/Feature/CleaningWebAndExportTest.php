<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Models\CleaningSchedule;
use App\Models\CleaningTask;
use App\Services\CleaningScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CleaningWebAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function adminWithRole(string $role): Admin
    {
        $admin = Admin::factory()->create();
        Role::findOrCreate($role, 'admin');
        $admin->assignRole($role);

        return $admin;
    }

    private function asAdmin(Admin $admin): self
    {
        Auth::forgetGuards();

        return $this->actingAs($admin, 'admin');
    }

    private function webp(): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagewebp($image);

        return UploadedFile::fake()->createWithContent('bukti.webp', ob_get_clean());
    }

    public function test_web_cleaning_routes_block_ob_and_operator_but_allow_ob_report_and_superadmin(): void
    {
        $urls = [
            '/admin/cleaning/areas',
            '/admin/cleaning/areas/print-qr',
            '/admin/cleaning/schedules',
            '/admin/cleaning/monitor',
            '/admin/cleaning/monitor/export',
        ];

        foreach (['ob', 'Operator'] as $deniedRole) {
            $actor = $this->adminWithRole($deniedRole);
            foreach ($urls as $url) {
                $this->asAdmin($actor)->get($url)->assertForbidden();
            }
        }

        foreach (['ob_report', 'superadmin'] as $allowedRole) {
            $actor = $this->adminWithRole($allowedRole);
            $this->asAdmin($actor)->get('/admin/cleaning/areas')->assertOk();
            $this->asAdmin($actor)->get('/admin/cleaning/areas/print-qr')->assertOk();
            $this->asAdmin($actor)->get('/admin/cleaning/schedules')->assertOk();
            $this->asAdmin($actor)->get('/admin/cleaning/monitor')->assertOk();
        }
    }

    public function test_area_crud_anti_cycle_and_regenerate_qr(): void
    {
        $coordinator = $this->adminWithRole('ob_report');

        $this->asAdmin($coordinator)->post('/admin/cleaning/areas', [
            'name' => 'Gedung Utama',
            'code' => 'gdg-utama',
            'floor_or_building' => 'Lantai 1',
            'is_active' => true,
        ])->assertRedirect();

        $parent = CleaningArea::where('code', 'GDG-UTAMA')->firstOrFail();

        $this->asAdmin($coordinator)->post('/admin/cleaning/areas', [
            'parent_id' => $parent->id,
            'name' => 'Pantry Timur',
            'code' => 'pantry-1',
            'floor_or_building' => 'Lantai 1',
        ])->assertRedirect();

        $child = CleaningArea::where('code', 'PANTRY-1')->firstOrFail();

        // Siklus: menjadikan turunan sebagai parent harus ditolak.
        $this->asAdmin($coordinator)->put("/admin/cleaning/areas/{$parent->id}", [
            'parent_id' => $child->id,
            'name' => 'Gedung Utama',
        ])->assertSessionHasErrors('parent_id');

        $oldToken = $child->qr_token;
        $this->asAdmin($coordinator)->post("/admin/cleaning/areas/{$child->id}/regenerate-qr")->assertRedirect();
        $this->assertNotSame($oldToken, $child->fresh()->qr_token);

        $this->asAdmin($coordinator)->delete("/admin/cleaning/areas/{$child->id}")->assertRedirect();
        $this->assertSoftDeleted('cleaning_areas', ['id' => $child->id]);
    }

    public function test_task_and_schedule_crud_and_inactive_task_excluded_from_submit(): void
    {
        $coordinator = $this->adminWithRole('ob_report');
        $ob = $this->adminWithRole('ob');
        $area = CleaningArea::create(['name' => 'Ruang Server']);

        $this->asAdmin($coordinator)->post('/admin/cleaning/tasks', [
            'name' => 'Sapu Lantai',
            'category' => 'Lantai',
            'is_active' => true,
        ])->assertRedirect();

        $this->asAdmin($coordinator)->post('/admin/cleaning/tasks', [
            'name' => 'Pel Lantai',
            'category' => 'Lantai',
            'is_active' => true,
        ])->assertRedirect();

        $t1 = CleaningTask::where('name', 'Sapu Lantai')->firstOrFail();
        $t2 = CleaningTask::where('name', 'Pel Lantai')->firstOrFail();

        $this->asAdmin($coordinator)->post('/admin/cleaning/schedules', [
            'cleaning_area_id' => $area->id,
            'title' => 'Pembersihan Mingguan',
            'frequency' => 'weekly',
            'days_of_week' => [1, 3, 5],
            'start_time' => '07:00',
            'deadline_time' => '09:00',
            'max_duration_minutes' => 30,
            'assigned_admin_id' => $ob->id,
            'tasks' => [
                ['cleaning_task_id' => $t1->id, 'is_required' => true],
                ['cleaning_task_id' => $t2->id, 'is_required' => false],
            ],
        ])->assertRedirect();

        $schedule = CleaningSchedule::firstOrFail();
        $this->assertSame('07:00:00', $schedule->start_time);
        $this->assertSame([1, 3, 5], $schedule->days_of_week);
        $this->assertCount(2, $schedule->scheduleTasks);

        $this->asAdmin($coordinator)->patch("/admin/cleaning/schedules/{$schedule->id}/toggle")->assertRedirect();
        $this->assertFalse($schedule->fresh()->is_active);
        $this->asAdmin($coordinator)->patch("/admin/cleaning/schedules/{$schedule->id}/toggle")->assertRedirect();
        $this->assertTrue($schedule->fresh()->is_active);

        // Nonaktifkan tugas ke-2 -> mengirim item tugas ke-2 harus ditolak 422/ValidationException.
        $t2->update(['is_active' => false]);
        $service = app(CleaningScheduleService::class);
        $this->expectException(ValidationException::class);
        $service->submitChecklist($ob, $schedule, [
            'scheduled_date' => '2026-12-22',
            'client_submission_id' => 'inactive-check-1',
            'items' => [
                ['cleaning_task_id' => $t1->id, 'is_checked' => true],
                ['cleaning_task_id' => $t2->id, 'is_checked' => true],
            ],
        ]);
    }

    public function test_monitor_excel_export_and_web_attachment_streaming(): void
    {
        $coordinator = $this->adminWithRole('ob_report');
        $ob = $this->adminWithRole('ob');
        $area = CleaningArea::create(['name' => 'Aula Utama']);
        $task = CleaningTask::create(['name' => 'Vacuum']);
        $schedule = CleaningSchedule::create([
            'cleaning_area_id' => $area->id,
            'title' => 'Pembersihan Pagi',
            'frequency' => 'daily',
            'start_time' => '06:30:00',
            'deadline_time' => '09:00:00',
        ]);
        $schedule->scheduleTasks()->create(['cleaning_task_id' => $task->id, 'sort_order' => 0]);

        [$log] = app(CleaningScheduleService::class)->submitChecklist(
            $ob,
            $schedule,
            [
                'scheduled_date' => '2026-12-22',
                'client_submission_id' => 'export-log-1',
                'items' => [['cleaning_task_id' => $task->id, 'is_checked' => true]],
                'notes' => 'Area bersih dan rapi',
            ],
            [$this->webp()]
        );

        $attachment = $log->attachments->firstOrFail();

        $this->asAdmin($coordinator)
            ->get("/admin/cleaning/attachments/{$attachment->id}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $response = $this->asAdmin($coordinator)
            ->get('/admin/cleaning/monitor/export?date_from=2026-12-22&date_to=2026-12-22')
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
        $this->assertSame(1, CleaningLog::count());
    }

    public function test_quick_store_task_endpoint_and_parent_building_inheritance(): void
    {
        $coordinator = $this->adminWithRole('ob_report');
        $ob = $this->adminWithRole('ob');

        // OB ditolak pada endpoint quick store task.
        $this->asAdmin($ob)
            ->postJson('/admin/cleaning/tasks/quick', ['name' => 'Menyapu'])
            ->assertForbidden();

        // Koordinator dapat membuat tugas baru & duplikat tidak membuat baris ganda.
        $first = $this->asAdmin($coordinator)
            ->postJson('/admin/cleaning/tasks/quick', ['name' => 'Menyapu'])
            ->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('task.name', 'Menyapu');

        $this->asAdmin($coordinator)
            ->postJson('/admin/cleaning/tasks/quick', ['name' => 'menyapu'])
            ->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('task.id', $first->json('task.id'));

        $this->assertSame(1, CleaningTask::count());

        // Menambah ruangan di bawah lantai tanpa mengisi gedung mewarisi gedung induk.
        $floor = CleaningArea::create([
            'name' => 'Lantai 1',
            'floor_or_building' => 'Gedung Cirendeu',
        ]);

        $this->asAdmin($coordinator)->post('/admin/cleaning/areas', [
            'parent_id' => $floor->id,
            'name' => 'Toilet',
        ])->assertRedirect();

        $toilet = CleaningArea::where('name', 'Toilet')->firstOrFail();
        $this->assertSame('Gedung Cirendeu', $toilet->floor_or_building);

        $this->asAdmin($coordinator)
            ->get('/admin/cleaning/areas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Cleaning/Areas/Index')
                ->has('areas', 2)
                ->has('tasks', 1)
                ->has('obAdmins')
            );
    }

    public function test_daily_schedule_accepts_empty_day_arrays_and_operator_with_checklist_permission(): void
    {
        $coordinator = $this->adminWithRole('ob_report');
        $operator = $this->adminWithRole('operator');
        $operator->givePermissionTo('akses-checklist-kebersihan');

        $area = CleaningArea::create(['name' => 'Pantry']);
        $task = CleaningTask::create(['name' => 'Cuci Wastafel']);

        // Simpan jadwal harian dengan array hari kosong seperti payload dialog UI.
        $this->asAdmin($coordinator)->post('/admin/cleaning/schedules', [
            'cleaning_area_id' => $area->id,
            'title' => 'Pembersihan Pagi',
            'frequency' => 'daily',
            'days_of_week' => [],
            'days_of_month' => [],
            'start_time' => '06:00',
            'deadline_time' => '09:00',
            'assigned_admin_id' => $operator->id,
            'is_active' => true,
            'tasks' => [
                ['cleaning_task_id' => $task->id, 'is_required' => true],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $schedule = CleaningSchedule::where('cleaning_area_id', $area->id)->firstOrFail();
        $this->assertSame('daily', $schedule->frequency);
        $this->assertNull($schedule->days_of_week);
        $this->assertNull($schedule->days_of_month);
        $this->assertTrue($operator->fresh()->canChecklistCleaning());

        // Operator GA dengan permission muncul di daftar obAdmins.
        $this->asAdmin($coordinator)
            ->get('/admin/cleaning/areas')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('obAdmins.0.id', $operator->id)
            );
    }

    public function test_monitor_daily_board_includes_pending_zones_sla_and_active_ob_tickets(): void
    {
        $coordinator = $this->adminWithRole('ob_report');
        $ob = $this->adminWithRole('ob');

        $floor = CleaningArea::create([
            'name' => 'Lantai 2',
            'floor_or_building' => 'Gedung Utama',
        ]);
        $roomDone = CleaningArea::create([
            'parent_id' => $floor->id,
            'name' => 'Ruang Kerja Lt. 2',
            'code' => 'QR-L2-RK',
            'floor_or_building' => 'Gedung Utama',
        ]);
        $roomPending = CleaningArea::create([
            'parent_id' => $floor->id,
            'name' => 'Pantry Lt. 2',
            'code' => 'QR-L2-PT',
            'floor_or_building' => 'Gedung Utama',
        ]);

        $task1 = CleaningTask::create(['name' => 'Menyapu']);
        $task2 = CleaningTask::create(['name' => 'Mengepel']);

        $schedDone = CleaningSchedule::create([
            'cleaning_area_id' => $roomDone->id,
            'title' => 'Shift Pagi',
            'frequency' => 'daily',
            'start_time' => '06:00:00',
            'deadline_time' => '09:00:00',
        ]);
        $schedDone->scheduleTasks()->create(['cleaning_task_id' => $task1->id, 'sort_order' => 0]);
        $schedDone->scheduleTasks()->create(['cleaning_task_id' => $task2->id, 'sort_order' => 1]);

        $schedPending = CleaningSchedule::create([
            'cleaning_area_id' => $roomPending->id,
            'title' => 'Shift Pagi',
            'frequency' => 'daily',
            'start_time' => '06:00:00',
            'deadline_time' => '09:00:00',
        ]);
        $schedPending->scheduleTasks()->create(['cleaning_task_id' => $task1->id, 'sort_order' => 0]);

        app(CleaningScheduleService::class)->submitChecklist(
            $ob,
            $schedDone,
            [
                'scheduled_date' => '2026-12-22',
                'client_submission_id' => 'board-done-1',
                'items' => [
                    ['cleaning_task_id' => $task1->id, 'is_checked' => true],
                    ['cleaning_task_id' => $task2->id, 'is_checked' => true],
                ],
            ]
        );

        $unit = \App\Models\Unit::create(['nama_unit' => 'GA', 'aktif' => true]);
        $subUnit = \App\Models\SubUnit::create([
            'unit_id' => $unit->id,
            'nama_layanan' => 'Sabun / Tisu Habis',
            'aktif' => true,
        ]);

        $activeObTicket = \App\Models\Ticket::create([
            'created_by_admin_id' => $ob->id,
            'unit_id' => $unit->id,
            'sub_unit_id' => $subUnit->id,
            'form_data' => ['keterangan' => 'Refill sabun cuci tangan menipis.'],
            'status' => 'on_proses',
            'priority' => 'Sedang',
            'source' => 'mobile',
        ]);

        \App\Models\Ticket::create([
            'created_by_admin_id' => $ob->id,
            'unit_id' => $unit->id,
            'sub_unit_id' => $subUnit->id,
            'form_data' => ['keterangan' => 'Sudah selesai sebelumnya.'],
            'status' => 'solve',
            'priority' => 'Sedang',
            'source' => 'mobile',
        ]);

        $this->asAdmin($coordinator)
            ->get('/admin/cleaning/monitor?date_from=2026-12-22&date_to=2026-12-22&floor=Gedung%20Utama')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Cleaning/Monitor/Index')
                ->where('board.summary.total', 2)
                ->where('board.summary.completed_on_time', 1)
                ->where('board.summary.completed_total', 1)
                ->where('board.summary.pending', 1)
                ->where('board.summary.sla_percent', 50)
                ->has('board.zones', 2)
                ->where('board.ob_tickets_count', 1)
                ->where('board.ob_tickets.0.id', $activeObTicket->id)
                ->where('board.ob_tickets.0.snippet', 'Refill sabun cuci tangan menipis.')
                ->has('floors', 1)
            );
    }
}
