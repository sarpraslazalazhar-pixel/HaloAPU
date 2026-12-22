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
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CleaningFoundationTest extends TestCase
{
    use RefreshDatabase;

    private CleaningScheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->service = app(CleaningScheduleService::class);
    }

    private function makeSchedule(array $overrides = [], int $taskCount = 3): CleaningSchedule
    {
        $area = CleaningArea::create(['name' => 'Ruang Rapat']);
        $schedule = CleaningSchedule::create($overrides + [
            'cleaning_area_id' => $area->id,
            'title' => 'Pagi',
            'frequency' => 'daily',
            'start_time' => '07:00:00',
            'deadline_time' => '09:00:00',
        ]);

        foreach (range(1, $taskCount) as $i) {
            $task = CleaningTask::create(['name' => "Tugas {$i}", 'sort_order' => $i]);
            $schedule->scheduleTasks()->create(['cleaning_task_id' => $task->id, 'sort_order' => $i]);
        }

        return $schedule->fresh();
    }

    private function webp(): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagewebp($image);
        $bytes = ob_get_clean();

        return UploadedFile::fake()->createWithContent('foto.webp', $bytes);
    }

    private function payload(CleaningSchedule $schedule, string $date, array $extra = []): array
    {
        return $extra + [
            'scheduled_date' => $date,
            'client_submission_id' => 'sub-'.uniqid(),
            'items' => $schedule->scheduleTasks->map(fn ($st) => [
                'cleaning_task_id' => $st->cleaning_task_id,
                'is_checked' => true,
            ])->all(),
        ];
    }

    public function test_roles_and_permission_exist_after_migration(): void
    {
        $this->assertTrue(Role::where('name', 'ob')->where('guard_name', 'admin')->exists());
        $report = Role::where('name', 'ob_report')->where('guard_name', 'admin')->first();
        $this->assertTrue($report->hasPermissionTo('akses-kelola-kebersihan'));
        $this->assertFalse(Role::where('name', 'ob')->first()->hasPermissionTo('akses-kelola-kebersihan'));
    }

    public function test_area_gets_uuid_qr_token_and_hierarchy(): void
    {
        $parent = CleaningArea::create(['name' => 'Gedung A']);
        $child = CleaningArea::create(['name' => 'Toilet', 'parent_id' => $parent->id]);

        $this->assertTrue(\Illuminate\Support\Str::isUuid($parent->qr_token));
        $this->assertNotSame($parent->qr_token, $child->qr_token);
        $this->assertSame([$child->id], $parent->descendantIds());
        $this->assertSame('Gedung A › Toilet', $child->full_name);
    }

    public function test_schedule_frequency_resolution(): void
    {
        $weekly = $this->makeSchedule(['frequency' => 'weekly', 'days_of_week' => [1]], 1);
        $monthly = $this->makeSchedule(['frequency' => 'monthly', 'days_of_month' => [15]], 1);

        $monday = Carbon::parse('2026-12-21', 'Asia/Jakarta');
        $tuesday = Carbon::parse('2026-12-22', 'Asia/Jakarta');

        $this->assertTrue($weekly->isActiveOnDate($monday));
        $this->assertFalse($weekly->isActiveOnDate($tuesday));
        $this->assertTrue($monthly->isActiveOnDate(Carbon::parse('2026-12-15', 'Asia/Jakarta')));
        $this->assertFalse($monthly->isActiveOnDate($tuesday));
    }

    public function test_submit_on_time_records_seconds_precision_and_duration(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:30:45', 'Asia/Jakarta'));
        $ob = Admin::factory()->create();
        $schedule = $this->makeSchedule();

        $log = $this->service->startScanSession($ob, $schedule, Carbon::now('Asia/Jakarta'));
        $this->assertSame('2026-12-22 08:30:45', $log->scanned_at->format('Y-m-d H:i:s'));

        Carbon::setTestNow(Carbon::parse('2026-12-22 08:41:05', 'Asia/Jakarta'));
        [$result, $replay] = $this->service->submitChecklist($ob, $schedule, $this->payload($schedule, '2026-12-22'));

        $this->assertFalse($replay);
        $this->assertSame(CleaningLog::STATUS_ON_TIME, $result->status);
        $this->assertSame(620, $result->duration_seconds);
        $this->assertSame('2026-12-22 08:41:05', $result->completed_at->format('Y-m-d H:i:s'));
        $this->assertCount(3, $result->items);
    }

    public function test_submit_after_deadline_or_over_max_duration_is_late(): void
    {
        $ob = Admin::factory()->create();

        Carbon::setTestNow(Carbon::parse('2026-12-22 09:00:01', 'Asia/Jakarta'));
        $a = $this->makeSchedule();
        [$late] = $this->service->submitChecklist($ob, $a, $this->payload($a, '2026-12-22'));
        $this->assertSame(CleaningLog::STATUS_LATE, $late->status);
        $this->assertSame(CleaningLog::LATE_PAST_DEADLINE, $late->late_reason);

        Carbon::setTestNow(Carbon::parse('2026-12-22 07:10:00', 'Asia/Jakarta'));
        $b = $this->makeSchedule(['max_duration_minutes' => 5]);
        $this->service->startScanSession($ob, $b, Carbon::now('Asia/Jakarta'));
        Carbon::setTestNow(Carbon::parse('2026-12-22 07:20:00', 'Asia/Jakarta'));
        [$slow] = $this->service->submitChecklist($ob, $b, $this->payload($b, '2026-12-22'));
        $this->assertSame(CleaningLog::LATE_EXCEEDED_DURATION, $slow->late_reason);
    }

    public function test_photo_count_rules_and_private_storage(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:00:00', 'Asia/Jakarta'));
        $ob = Admin::factory()->create();
        $schedule = $this->makeSchedule();

        try {
            $this->service->submitChecklist($ob, $schedule, $this->payload($schedule, '2026-12-22'), [
                $this->webp(), $this->webp(), $this->webp(), $this->webp(),
            ]);
            $this->fail('Foto melebihi jumlah tugas harus ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photos', $e->errors());
        }
        $this->assertSame(0, CleaningLog::count());

        [$log] = $this->service->submitChecklist($ob, $schedule, $this->payload($schedule, '2026-12-22'), [$this->webp()]);
        $attachment = $log->attachments->first();

        $this->assertCount(1, $log->attachments);
        $this->assertStringStartsWith('cleaning/2026/12/', $attachment->file_path);
        Storage::disk('local')->assertExists($attachment->file_path);
    }

    public function test_zero_photos_is_allowed_and_non_image_is_rejected(): void
    {
        $ob = Admin::factory()->create();
        $schedule = $this->makeSchedule();

        [$log] = $this->service->submitChecklist($ob, $schedule, $this->payload($schedule, '2026-12-22'));
        $this->assertCount(0, $log->attachments);

        $other = $this->makeSchedule();
        $this->expectException(ValidationException::class);
        $this->service->submitChecklist($ob, $other, $this->payload($other, '2026-12-22'), [
            UploadedFile::fake()->create('x.png', 5, 'image/png'),
        ]);
    }

    public function test_idempotent_replay_returns_same_log(): void
    {
        $ob = Admin::factory()->create();
        $schedule = $this->makeSchedule();
        $payload = $this->payload($schedule, '2026-12-22', ['client_submission_id' => 'abc-123']);

        [$first, $replay1] = $this->service->submitChecklist($ob, $schedule, $payload);
        [$second, $replay2] = $this->service->submitChecklist($ob, $schedule, $payload);

        $this->assertFalse($replay1);
        $this->assertTrue($replay2);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, CleaningLog::count());
    }

    public function test_mark_missed_and_late_submission_after_missed(): void
    {
        $ob = Admin::factory()->create();
        Carbon::setTestNow(Carbon::parse('2026-12-21 06:00:00', 'Asia/Jakarta'));
        $schedule = $this->makeSchedule();

        Carbon::setTestNow(Carbon::parse('2026-12-22 09:30:00', 'Asia/Jakarta'));
        $this->assertSame(2, $this->service->markMissedSchedules(null, null, true));
        $this->assertSame(0, CleaningLog::count());

        $this->assertSame(2, $this->service->markMissedSchedules());
        $this->assertSame(0, $this->service->markMissedSchedules());
        $this->assertSame(2, CleaningLog::where('status', CleaningLog::STATUS_MISSED)->count());

        [$log] = $this->service->submitChecklist($ob, $schedule, $this->payload($schedule, '2026-12-22'));
        $this->assertSame(CleaningLog::STATUS_LATE, $log->status);
    }

    public function test_prune_old_photos_keeps_logs(): void
    {
        $ob = Admin::factory()->create();
        $schedule = $this->makeSchedule();
        [$log] = $this->service->submitChecklist($ob, $schedule, $this->payload($schedule, '2026-12-22'), [$this->webp()]);
        $attachment = $log->attachments->first();
        $attachment->forceFill(['created_at' => now()->subDays(100)])->save();

        $this->assertSame(['deleted' => 1, 'missing' => 0], $this->service->pruneOldPhotos(90, true));
        Storage::disk('local')->assertExists($attachment->file_path);

        $this->assertSame(['deleted' => 1, 'missing' => 0], $this->service->pruneOldPhotos(90));
        Storage::disk('local')->assertMissing($attachment->file_path);
        $this->assertSame(0, $log->attachments()->count());
        $this->assertNotNull(CleaningLog::find($log->id));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
