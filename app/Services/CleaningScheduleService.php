<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Models\CleaningLogAttachment;
use App\Models\CleaningSchedule;
use App\Models\Ticket;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Logika inti Jadwal & Monitoring Kebersihan OB.
 *
 * Seluruh waktu memakai timezone aplikasi (`app.timezone`, default Asia/Jakarta)
 * dan dicatat hingga detik (`Y-m-d H:i:s`).
 */
class CleaningScheduleService
{
    public const ALLOWED_PHOTO_MIMES = ['image/webp', 'image/avif'];

    public function tz(): string
    {
        return (string) config('app.timezone', 'Asia/Jakarta');
    }

    public function now(): Carbon
    {
        return Carbon::now($this->tz());
    }

    public function fmt(?Carbon $value): ?string
    {
        return $value?->copy()->timezone($this->tz())->format(CleaningLog::DATETIME_FORMAT);
    }

    private function parseDateTime(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat(CleaningLog::DATETIME_FORMAT, trim($value), $this->tz());
        } catch (Throwable) {
            return null;
        }
    }

    // ───────────────────────── Resolusi jadwal ─────────────────────────

    /** @return Collection<int, CleaningSchedule> */
    public function resolveActiveSchedulesForDate(Carbon $date, ?int $areaId = null, ?int $obAdminId = null): Collection
    {
        $date = $date->copy()->timezone($this->tz())->startOfDay();

        return CleaningSchedule::query()
            ->active()
            ->whereHas('area', fn ($q) => $q->where('is_active', true))
            ->when($areaId, fn ($q) => $q->where('cleaning_area_id', $areaId))
            ->when($obAdminId, fn ($q) => $q->where(
                fn ($qq) => $qq->whereNull('assigned_admin_id')->orWhere('assigned_admin_id', $obAdminId)
            ))
            ->with(['area.parent', 'tasks' => fn ($q) => $q->where('cleaning_tasks.is_active', true)])
            ->orderBy('start_time')
            ->get()
            ->filter(fn (CleaningSchedule $s) => $s->isActiveOnDate($date))
            ->values();
    }

    // ───────────────────────── Sesi scan ─────────────────────────

    /** Memulai (atau melanjutkan) sesi checklist OB untuk jadwal pada tanggal tertentu. */
    public function startScanSession(Admin $ob, CleaningSchedule $schedule, Carbon $date): CleaningLog
    {
        $scheduledDate = $date->copy()->timezone($this->tz())->toDateString();

        return DB::transaction(function () use ($ob, $schedule, $scheduledDate) {
            $log = CleaningLog::where('cleaning_schedule_id', $schedule->id)
                ->whereDate('scheduled_date', $scheduledDate)
                ->lockForUpdate()
                ->first();

            if (! $log) {
                return CleaningLog::create([
                    'cleaning_schedule_id' => $schedule->id,
                    'cleaning_area_id' => $schedule->cleaning_area_id,
                    'ob_admin_id' => $ob->id,
                    'scheduled_date' => $scheduledDate,
                    'status' => CleaningLog::STATUS_IN_PROGRESS,
                    'scanned_at' => $this->now(),
                ]);
            }

            if (! $log->isCompleted()) {
                $updates = [];
                if ($log->status === CleaningLog::STATUS_MISSED || ! $log->scanned_at) {
                    $updates['scanned_at'] = $this->now();
                    $updates['status'] = CleaningLog::STATUS_IN_PROGRESS;
                }
                if (! $log->ob_admin_id) {
                    $updates['ob_admin_id'] = $ob->id;
                }
                if ($updates) {
                    $log->update($updates);
                }
            }

            return $log->refresh();
        });
    }

    // ───────────────────────── Submit checklist ─────────────────────────

    /**
     * @param  array<string, mixed>  $data  scheduled_date, client_submission_id, scanned_at?, completed_at?,
     *                                      is_offline_submission?, notes?, items[]
     * @param  array<int, UploadedFile>  $photos
     * @param  array<int, int|string|null>  $photoTaskIds  sejajar dengan $photos
     * @return array{0: CleaningLog, 1: bool} [log, idempotent_replay]
     */
    public function submitChecklist(Admin $ob, CleaningSchedule $schedule, array $data, array $photos = [], array $photoTaskIds = []): array
    {
        $clientId = (string) ($data['client_submission_id'] ?? '');
        if ($clientId !== '') {
            $replay = CleaningLog::where('client_submission_id', $clientId)->first();
            if ($replay) {
                return [$replay->load(['items', 'attachments']), true];
            }
        }

        $taskIds = $schedule->scheduleTasks()
            ->whereHas('task', fn ($q) => $q->where('is_active', true))
            ->pluck('cleaning_task_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($photos) > count($taskIds)) {
            throw ValidationException::withMessages([
                'photos' => 'Jumlah foto ('.count($photos).') tidak boleh melebihi jumlah tugas ('.count($taskIds).').',
            ]);
        }

        $submitted = collect($data['items'] ?? [])->keyBy(fn ($item) => (int) ($item['cleaning_task_id'] ?? 0));
        $unknown = $submitted->keys()->diff($taskIds);
        if ($unknown->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Terdapat tugas yang bukan bagian dari jadwal ini.']);
        }

        $now = $this->now();
        $scheduledDate = Carbon::createFromFormat('Y-m-d', (string) $data['scheduled_date'], $this->tz())->startOfDay();
        $isOffline = (bool) ($data['is_offline_submission'] ?? false);
        $completedAt = $now->copy();

        if ($isOffline && ($deviceTime = $this->parseDateTime($data['completed_at'] ?? null))) {
            if ($deviceTime->gt($now->copy()->addSeconds((int) config('cleaning.offline_future_tolerance_seconds')))) {
                $deviceTime = $now->copy();
            }
            if ($deviceTime->lt($now->copy()->subHours((int) config('cleaning.offline_max_age_hours')))) {
                throw ValidationException::withMessages(['completed_at' => 'Waktu penyelesaian terlalu lama; kirim ulang tidak diizinkan.']);
            }
            $completedAt = $deviceTime;
        }

        $storedAttachments = [];

        try {
            $log = DB::transaction(function () use (
                $ob, $schedule, $data, $photos, $photoTaskIds, $taskIds, $submitted,
                $now, $scheduledDate, $isOffline, $completedAt, $clientId, &$storedAttachments
            ) {
                $log = CleaningLog::where('cleaning_schedule_id', $schedule->id)
                    ->whereDate('scheduled_date', $scheduledDate->toDateString())
                    ->lockForUpdate()
                    ->first();

                if ($log && $log->isCompleted()) {
                    throw ValidationException::withMessages(['cleaning_schedule_id' => 'Jadwal ini sudah diselesaikan.']);
                }

                $scannedAt = $this->parseDateTime($data['scanned_at'] ?? null) ?? $log?->scanned_at ?? $completedAt;
                if ($scannedAt->gt($completedAt)) {
                    $scannedAt = $completedAt->copy();
                }

                $duration = max(0, $completedAt->getTimestamp() - $scannedAt->getTimestamp());
                [$status, $lateReason] = $this->evaluateStatus($schedule, $scheduledDate, $completedAt, $duration);

                $attributes = [
                    'ob_admin_id' => $ob->id,
                    'client_submission_id' => $clientId !== '' ? $clientId : null,
                    'scanned_at' => $scannedAt,
                    'completed_at' => $completedAt,
                    'duration_seconds' => $duration,
                    'status' => $status,
                    'late_reason' => $lateReason,
                    'notes' => $data['notes'] ?? null,
                    'is_offline_submission' => $isOffline,
                    'synced_at' => $isOffline ? $now : null,
                ];

                if ($log) {
                    $log->update($attributes);
                } else {
                    $log = CleaningLog::create($attributes + [
                        'cleaning_schedule_id' => $schedule->id,
                        'cleaning_area_id' => $schedule->cleaning_area_id,
                        'scheduled_date' => $scheduledDate->toDateString(),
                    ]);
                }

                foreach ($taskIds as $taskId) {
                    $item = $submitted->get($taskId, []);
                    $checked = (bool) ($item['is_checked'] ?? false);
                    $checkedAt = $checked
                        ? ($this->parseDateTime($item['checked_at'] ?? null) ?? $completedAt)
                        : null;

                    $log->items()->updateOrCreate(
                        ['cleaning_task_id' => $taskId],
                        ['is_checked' => $checked, 'checked_at' => $checkedAt, 'notes' => $item['notes'] ?? null]
                    );
                }

                foreach (array_values($photos) as $index => $photo) {
                    $taskId = isset($photoTaskIds[$index]) && in_array((int) $photoTaskIds[$index], $taskIds, true)
                        ? (int) $photoTaskIds[$index]
                        : null;

                    $attachment = $this->storePhoto($photo, $log, $taskId, $ob, $completedAt);
                    $storedAttachments[] = $attachment;
                }

                return $log;
            });
        } catch (Throwable $e) {
            foreach ($storedAttachments as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->file_path);
            }

            throw $e;
        }

        return [$log->load(['items', 'attachments']), false];
    }

    /** @return array{0: string, 1: string|null} */
    public function evaluateStatus(CleaningSchedule $schedule, Carbon $scheduledDate, Carbon $completedAt, int $durationSeconds): array
    {
        $pastDeadline = $completedAt->gt($schedule->windowFor($scheduledDate)['deadline']);
        $exceeded = $schedule->max_duration_minutes
            && $durationSeconds > ((int) $schedule->max_duration_minutes * 60);

        if (! $pastDeadline && ! $exceeded) {
            return [CleaningLog::STATUS_ON_TIME, null];
        }

        $reason = match (true) {
            $pastDeadline && $exceeded => CleaningLog::LATE_BOTH,
            $pastDeadline => CleaningLog::LATE_PAST_DEADLINE,
            default => CleaningLog::LATE_EXCEEDED_DURATION,
        };

        return [CleaningLog::STATUS_LATE, $reason];
    }

    // ───────────────────────── Foto private ─────────────────────────

    public function storePhoto(UploadedFile $file, CleaningLog $log, ?int $taskId, Admin $ob, ?Carbon $capturedAt = null): CleaningLogAttachment
    {
        $mime = strtolower((string) $file->getMimeType());
        if (! in_array($mime, self::ALLOWED_PHOTO_MIMES, true)) {
            throw ValidationException::withMessages(['photos' => 'Format foto harus WebP atau AVIF.']);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $extension = $mime === 'image/avif' ? 'avif' : 'webp';

        // AVIF di server bersifat opsional; wajib cek fungsi GD dan fallback ke WebP.
        if ($extension === 'webp' && config('cleaning.convert_to_avif')) {
            $avif = $this->convertToAvif($contents);
            if ($avif !== null) {
                $contents = $avif;
                $extension = 'avif';
                $mime = 'image/avif';
            }
        }

        $disk = (string) config('cleaning.storage_disk', 'local');
        $directory = trim((string) config('cleaning.storage_dir', 'cleaning'), '/').'/'.$this->now()->format('Y/m');
        $path = $directory.'/'.Str::uuid().'.'.$extension;

        Storage::disk($disk)->put($path, $contents);

        $dimensions = @getimagesizefromstring($contents) ?: [null, null];

        return $log->attachments()->create([
            'cleaning_task_id' => $taskId,
            'disk' => $disk,
            'file_path' => $path,
            'original_name' => Str::limit(basename((string) $file->getClientOriginalName()) ?: 'foto.'.$extension, 200, ''),
            'mime_type' => $mime,
            'size_bytes' => strlen($contents),
            'width' => $dimensions[0] ?? null,
            'height' => $dimensions[1] ?? null,
            'captured_at' => $capturedAt,
            'uploaded_by_admin_id' => $ob->id,
        ]);
    }

    private function convertToAvif(string $contents): ?string
    {
        if (! function_exists('imageavif') || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return null;
        }

        ob_start();
        $ok = @imageavif($image, null, (int) config('cleaning.avif_quality', 65));
        $output = (string) ob_get_clean();
        unset($image);

        return $ok && $output !== '' ? $output : null;
    }

    // ───────────────────────── Cron ─────────────────────────

    /** Menandai jadwal yang lewat deadline tanpa penyelesaian sebagai `missed`. */
    public function markMissedSchedules(?Carbon $now = null, ?string $date = null, bool $dryRun = false): int
    {
        $now = ($now ?? $this->now())->copy()->timezone($this->tz());
        $dates = $date
            ? [Carbon::createFromFormat('Y-m-d', $date, $this->tz())->startOfDay()]
            : [$now->copy()->subDay()->startOfDay(), $now->copy()->startOfDay()];

        $count = 0;

        foreach ($dates as $day) {
            foreach ($this->resolveActiveSchedulesForDate($day) as $schedule) {
                $deadline = $schedule->windowFor($day)['deadline'];
                if ($deadline->gt($now)) {
                    continue;
                }
                // Jadwal baru dibuat setelah deadline tidak boleh langsung dianggap terlewat.
                if ($schedule->created_at && $schedule->created_at->gt($deadline)) {
                    continue;
                }

                $log = CleaningLog::where('cleaning_schedule_id', $schedule->id)
                    ->whereDate('scheduled_date', $day->toDateString())
                    ->first();

                if ($log && ($log->isCompleted() || $log->status === CleaningLog::STATUS_MISSED)) {
                    continue;
                }

                $count++;
                if ($dryRun) {
                    continue;
                }

                if ($log) {
                    $log->update(['status' => CleaningLog::STATUS_MISSED]);
                } else {
                    CleaningLog::create([
                        'cleaning_schedule_id' => $schedule->id,
                        'cleaning_area_id' => $schedule->cleaning_area_id,
                        'scheduled_date' => $day->toDateString(),
                        'status' => CleaningLog::STATUS_MISSED,
                    ]);
                }
            }
        }

        return $count;
    }

    /**
     * Menghapus foto lebih lama dari $days hari. Log & item checklist tetap utuh.
     *
     * @return array{deleted: int, missing: int}
     */
    public function pruneOldPhotos(int $days = 90, bool $dryRun = false): array
    {
        $cutoff = $this->now()->subDays(max(1, $days));
        $deleted = 0;
        $missing = 0;

        CleaningLogAttachment::where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($attachments) use ($dryRun, &$deleted, &$missing) {
                foreach ($attachments as $attachment) {
                    $storage = Storage::disk($attachment->disk);
                    $exists = $storage->exists($attachment->file_path);
                    $exists ? $deleted++ : $missing++;

                    if ($dryRun) {
                        continue;
                    }

                    if ($exists) {
                        $storage->delete($attachment->file_path);
                        $directory = dirname($attachment->file_path);
                        if ($storage->allFiles($directory) === []) {
                            $storage->deleteDirectory($directory);
                        }
                    }
                    $attachment->delete();
                }
            });

        return ['deleted' => $deleted, 'missing' => $missing];
    }

    // ───────────────────────── Payload API / Web ─────────────────────────

    /** @return array<string, mixed> */
    public function areaPayload(CleaningArea $area): array
    {
        $area->loadMissing('parent');

        return [
            'id' => $area->id,
            'parent_id' => $area->parent_id,
            'parent_name' => $area->parent?->name,
            'name' => $area->name,
            'full_name' => $area->full_name,
            'code' => $area->code,
            'floor_or_building' => $area->floor_or_building,
            'description' => $area->description,
            'is_active' => $area->is_active,
        ];
    }

    /** @return array<string, mixed> */
    public function schedulePayload(CleaningSchedule $schedule, Carbon $date, ?CleaningLog $log = null): array
    {
        $window = $schedule->windowFor($date);
        $tasks = $schedule->relationLoaded('tasks') ? $schedule->tasks : $schedule->tasks()->get();

        return [
            'id' => $schedule->id,
            'title' => $schedule->title,
            'frequency' => $schedule->frequency,
            'start_time' => Carbon::parse($schedule->start_time)->format('H:i:s'),
            'deadline_time' => Carbon::parse($schedule->deadline_time)->format('H:i:s'),
            'window_start' => $this->fmt($window['start']),
            'window_deadline' => $this->fmt($window['deadline']),
            'max_duration_minutes' => $schedule->max_duration_minutes,
            'max_photos' => $tasks->count(),
            'status' => $log?->status ?? 'pending',
            'log_id' => $log?->id,
            'area' => $schedule->relationLoaded('area') && $schedule->area ? $this->areaPayload($schedule->area) : null,
            'tasks' => $tasks->map(fn ($task) => [
                'id' => $task->id,
                'name' => $task->name,
                'category' => $task->category,
                'description' => $task->description,
                'default_photo_required' => (bool) $task->default_photo_required,
                'is_required' => (bool) ($task->pivot->is_required ?? true),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function logPayload(CleaningLog $log, bool $detail = false): array
    {
        $log->loadMissing(['area.parent', 'schedule', 'obAdmin']);

        $payload = [
            'id' => $log->id,
            'scheduled_date' => $log->scheduled_date?->format('Y-m-d'),
            'status' => $log->status,
            'late_reason' => $log->late_reason,
            'scanned_at' => $this->fmt($log->scanned_at),
            'completed_at' => $this->fmt($log->completed_at),
            'duration_seconds' => $log->duration_seconds,
            'is_offline_submission' => $log->is_offline_submission,
            'synced_at' => $this->fmt($log->synced_at),
            'notes' => $log->notes,
            'area' => $log->area ? $this->areaPayload($log->area) : null,
            'schedule' => $log->schedule ? [
                'id' => $log->schedule->id,
                'title' => $log->schedule->title,
                'start_time' => Carbon::parse($log->schedule->start_time)->format('H:i:s'),
                'deadline_time' => Carbon::parse($log->schedule->deadline_time)->format('H:i:s'),
                'max_duration_minutes' => $log->schedule->max_duration_minutes,
            ] : null,
            'ob' => $log->obAdmin ? ['id' => $log->obAdmin->id, 'name' => $log->obAdmin->name] : null,
            'photos_count' => isset($log->attachments_count)
                ? (int) $log->attachments_count
                : ($log->relationLoaded('attachments') ? $log->attachments->count() : $log->attachments()->count()),
            'checked_items_count' => isset($log->checked_items_count)
                ? (int) $log->checked_items_count
                : ($log->relationLoaded('items') ? $log->items->where('is_checked', true)->count() : null),
            'total_items_count' => isset($log->total_items_count)
                ? (int) $log->total_items_count
                : ($log->relationLoaded('items') ? $log->items->count() : null),
        ];

        if ($detail) {
            $log->loadMissing(['items.task', 'attachments']);
            $payload['items'] = $log->items->map(fn ($item) => [
                'cleaning_task_id' => $item->cleaning_task_id,
                'name' => $item->task?->name,
                'is_checked' => $item->is_checked,
                'checked_at' => $this->fmt($item->checked_at),
                'notes' => $item->notes,
            ])->values()->all();
            $payload['attachments'] = $log->attachments->map(fn ($a) => [
                'id' => $a->id,
                'cleaning_task_id' => $a->cleaning_task_id,
                'mime_type' => $a->mime_type,
                'captured_at' => $this->fmt($a->captured_at),
                'url' => url('api/admin/cleaning/attachments/'.$a->id),
            ])->values()->all();
        }

        return $payload;
    }

    /** @return array<string, mixed>|null Log terakhir yang selesai pada ruangan (untuk info read-only). */
    public function lastCompletedPayload(CleaningArea $area): ?array
    {
        $log = CleaningLog::where('cleaning_area_id', $area->id)
            ->whereIn('status', [CleaningLog::STATUS_ON_TIME, CleaningLog::STATUS_LATE])
            ->orderByDesc('completed_at')
            ->first();

        return $log ? $this->logPayload($log, true) : null;
    }

    /** @return array<string, mixed> */
    public function buildMyTodayPayload(Admin $ob, ?Carbon $date = null): array
    {
        $date = ($date ?? $this->now())->copy()->timezone($this->tz())->startOfDay();
        $schedules = $this->resolveActiveSchedulesForDate($date, null, $ob->id);

        $logs = CleaningLog::whereIn('cleaning_schedule_id', $schedules->pluck('id'))
            ->whereDate('scheduled_date', $date->toDateString())
            ->get()
            ->keyBy('cleaning_schedule_id');

        $items = $schedules->map(fn ($s) => $this->schedulePayload($s, $date, $logs->get($s->id)))->values();

        return [
            'date' => $date->toDateString(),
            'summary' => [
                'total' => $items->count(),
                'pending' => $items->where('status', 'pending')->count(),
                'in_progress' => $items->where('status', CleaningLog::STATUS_IN_PROGRESS)->count(),
                'completed_on_time' => $items->where('status', CleaningLog::STATUS_ON_TIME)->count(),
                'completed_late' => $items->where('status', CleaningLog::STATUS_LATE)->count(),
                'missed' => $items->where('status', CleaningLog::STATUS_MISSED)->count(),
            ],
            'items' => $items->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  date, date_from, date_to, status, area_id, ob_admin_id, search
     * @return array<string, mixed>
     */
    public function buildMonitorData(array $filters, bool $detail = false): array
    {
        $today = $this->now()->startOfDay();
        $from = ! empty($filters['date_from']) ? $filters['date_from'] : ($filters['date'] ?? $today->toDateString());
        $to = ! empty($filters['date_to']) ? $filters['date_to'] : ($filters['date'] ?? $from);

        $query = CleaningLog::query()
            ->with(['area.parent', 'schedule', 'obAdmin'])
            ->withCount([
                'attachments',
                'items as total_items_count',
                'items as checked_items_count' => fn ($q) => $q->where('is_checked', true),
            ])
            ->whereDate('scheduled_date', '>=', $from)
            ->whereDate('scheduled_date', '<=', $to);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['ob_admin_id'])) {
            $query->where('ob_admin_id', (int) $filters['ob_admin_id']);
        }
        if (! empty($filters['area_id'])) {
            $area = CleaningArea::withTrashed()->find((int) $filters['area_id']);
            $ids = $area ? array_merge([$area->id], $area->descendantIds()) : [0];
            $query->whereIn('cleaning_area_id', $ids);
        }
        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($term) {
                $q->whereHas('area', fn ($a) => $a->where('name', 'like', $term))
                    ->orWhereHas('obAdmin', fn ($a) => $a->where('name', 'like', $term)->orWhere('username', 'like', $term));
            });
        }

        $logs = $query->orderByDesc('scheduled_date')->orderByDesc('scanned_at')->orderByDesc('id')->get();

        $summary = [
            'total' => $logs->count(),
            'completed_on_time' => $logs->where('status', CleaningLog::STATUS_ON_TIME)->count(),
            'completed_late' => $logs->where('status', CleaningLog::STATUS_LATE)->count(),
            'in_progress' => $logs->where('status', CleaningLog::STATUS_IN_PROGRESS)->count(),
            'missed' => $logs->where('status', CleaningLog::STATUS_MISSED)->count(),
        ];

        return [
            'summary' => $summary,
            'items' => $logs->map(fn ($log) => $this->logPayload($log, $detail))->values()->all(),
            'filters' => [
                'date_from' => $from,
                'date_to' => $to,
                'status' => $filters['status'] ?? null,
                'area_id' => $filters['area_id'] ?? null,
                'ob_admin_id' => $filters['ob_admin_id'] ?? null,
                'search' => $filters['search'] ?? null,
            ],
        ];
    }

    /**
     * Data papan monitoring harian per ruangan/jadwal aktif (termasuk yang belum discan)
     * beserta daftar tiket aktif yang dilaporkan petugas OB.
     *
     * @param  array<string, mixed>  $filters  date_from, date_to, floor, area_id, ob_admin_id, search
     * @return array<string, mixed>
     */
    public function buildDailyBoardData(array $filters, ?Admin $viewer = null, bool $useWebAttachmentUrls = false): array
    {
        $boardDateStr = ! empty($filters['date_to'])
            ? (string) $filters['date_to']
            : (! empty($filters['date_from']) ? (string) $filters['date_from'] : $this->now()->toDateString());
        $boardDate = Carbon::createFromFormat('Y-m-d', $boardDateStr, $this->tz())->startOfDay();

        $areaIdFilter = ! empty($filters['area_id']) ? (int) $filters['area_id'] : null;
        $areaIds = null;
        if ($areaIdFilter !== null) {
            $area = CleaningArea::withTrashed()->find($areaIdFilter);
            $areaIds = $area ? array_merge([$area->id], $area->descendantIds()) : [0];
        }

        $floorFilter = isset($filters['floor']) && trim((string) $filters['floor']) !== ''
            ? trim((string) $filters['floor'])
            : null;
        $obFilter = ! empty($filters['ob_admin_id']) ? (int) $filters['ob_admin_id'] : null;
        $searchNeedle = isset($filters['search']) && trim((string) $filters['search']) !== ''
            ? mb_strtolower(trim((string) $filters['search']))
            : null;

        $schedules = $this->resolveActiveSchedulesForDate($boardDate, null, null)
            ->load(['assignedAdmin:id,name,username']);

        $logsBySchedule = CleaningLog::query()
            ->whereIn('cleaning_schedule_id', $schedules->pluck('id'))
            ->whereDate('scheduled_date', $boardDate->toDateString())
            ->with(['area.parent', 'schedule', 'obAdmin', 'items.task', 'attachments'])
            ->withCount([
                'attachments',
                'items as total_items_count',
                'items as checked_items_count' => fn ($q) => $q->where('is_checked', true),
            ])
            ->get()
            ->keyBy('cleaning_schedule_id');

        $zones = $schedules->map(function (CleaningSchedule $schedule) use ($boardDate, $logsBySchedule, $useWebAttachmentUrls) {
            $log = $logsBySchedule->get($schedule->id);
            $window = $schedule->windowFor($boardDate);
            $status = $log?->status ?? 'pending';
            $totalTasks = $schedule->tasks->count();
            $checkedByTask = $log
                ? $log->items->pluck('is_checked', 'cleaning_task_id')
                : collect();
            $checkedCount = $log
                ? (int) ($log->checked_items_count ?? $log->items->where('is_checked', true)->count())
                : 0;

            $logPayload = null;
            if ($log) {
                $logPayload = $this->logPayload($log, true);
                if ($useWebAttachmentUrls && ! empty($logPayload['attachments'])) {
                    $logPayload['attachments'] = collect($logPayload['attachments'])->map(fn (array $att) => [
                        ...$att,
                        'url' => route('admin.cleaning.attachments.stream', $att['id']),
                    ])->values()->all();
                }
            }

            return [
                'schedule_id' => $schedule->id,
                'schedule_title' => $schedule->title,
                'frequency' => $schedule->frequency,
                'start_time' => Carbon::parse($schedule->start_time)->format('H:i'),
                'deadline_time' => Carbon::parse($schedule->deadline_time)->format('H:i'),
                'window_deadline' => $this->fmt($window['deadline']),
                'max_duration_minutes' => $schedule->max_duration_minutes,
                'status' => $status,
                'late_reason' => $log?->late_reason,
                'assigned_ob' => $schedule->assignedAdmin
                    ? ['id' => $schedule->assignedAdmin->id, 'name' => $schedule->assignedAdmin->name ?: $schedule->assignedAdmin->username]
                    : null,
                'ob' => $log?->obAdmin
                    ? ['id' => $log->obAdmin->id, 'name' => $log->obAdmin->name ?: $log->obAdmin->username]
                    : null,
                'area' => $schedule->area ? $this->areaPayload($schedule->area) : null,
                'checked_items_count' => $checkedCount,
                'total_items_count' => $totalTasks,
                'photos_count' => $log ? (int) ($log->attachments_count ?? $log->attachments->count()) : 0,
                'scanned_at' => $this->fmt($log?->scanned_at),
                'completed_at' => $this->fmt($log?->completed_at),
                'notes' => $log?->notes,
                'tasks' => $schedule->tasks->map(fn ($task) => [
                    'id' => $task->id,
                    'name' => $task->name,
                    'is_checked' => (bool) ($checkedByTask->get($task->id) ?? false),
                ])->values()->all(),
                'log' => $logPayload,
            ];
        })->filter(function (array $zone) use ($areaIds, $floorFilter, $obFilter, $searchNeedle) {
            if ($areaIds !== null && ! in_array((int) ($zone['area']['id'] ?? 0), $areaIds, true)) {
                return false;
            }
            if ($floorFilter !== null && ($zone['area']['floor_or_building'] ?? null) !== $floorFilter) {
                return false;
            }
            if ($obFilter !== null) {
                $matchesLog = (int) ($zone['ob']['id'] ?? 0) === $obFilter;
                $matchesAssigned = (int) ($zone['assigned_ob']['id'] ?? 0) === $obFilter;
                if (! $matchesLog && ! $matchesAssigned) {
                    return false;
                }
            }
            if ($searchNeedle !== null) {
                $haystack = mb_strtolower(implode(' ', [
                    $zone['area']['name'] ?? '',
                    $zone['area']['full_name'] ?? '',
                    $zone['area']['code'] ?? '',
                    $zone['area']['floor_or_building'] ?? '',
                    $zone['schedule_title'] ?? '',
                    $zone['ob']['name'] ?? '',
                    $zone['assigned_ob']['name'] ?? '',
                ]));
                if (! str_contains($haystack, $searchNeedle)) {
                    return false;
                }
            }

            return true;
        })->sortBy(fn (array $z) => implode('|', [
            (string) ($z['area']['floor_or_building'] ?? 'zzz'),
            (string) ($z['area']['parent_name'] ?? ''),
            (string) ($z['area']['name'] ?? ''),
            (string) ($z['start_time'] ?? ''),
        ]))->values();

        $total = $zones->count();
        $onTime = $zones->where('status', CleaningLog::STATUS_ON_TIME)->count();
        $late = $zones->where('status', CleaningLog::STATUS_LATE)->count();
        $inProgress = $zones->where('status', CleaningLog::STATUS_IN_PROGRESS)->count();
        $missed = $zones->where('status', CleaningLog::STATUS_MISSED)->count();
        $pending = $zones->where('status', 'pending')->count();

        $obTicketsPayload = $this->buildActiveObTicketsPayload($viewer);

        return [
            'date' => $boardDate->toDateString(),
            'generated_at' => $this->now()->format('H:i:s'),
            'summary' => [
                'total' => $total,
                'completed_on_time' => $onTime,
                'completed_late' => $late,
                'completed_total' => $onTime + $late,
                'in_progress' => $inProgress,
                'missed' => $missed,
                'pending' => $pending,
                'attention_count' => $inProgress + $late + $missed,
                'sla_percent' => $total > 0 ? (int) round(($onTime / $total) * 100) : 0,
            ],
            'zones' => $zones->all(),
            'ob_tickets' => $obTicketsPayload['items'],
            'ob_tickets_count' => $obTicketsPayload['total'],
        ];
    }

    /** @return array{total: int, items: array<int, array<string, mixed>>} */
    private function buildActiveObTicketsPayload(?Admin $viewer): array
    {
        $obWorkerIds = Admin::query()->cleaningWorkers()->pluck('id')->all();
        if ($obWorkerIds === []) {
            return ['total' => 0, 'items' => []];
        }

        $baseQuery = Ticket::query()
            ->whereIn('created_by_admin_id', $obWorkerIds)
            ->whereIn('status', ['open', 'on_proses', 'pending', 'need_revision']);

        $total = (clone $baseQuery)->count();
        $tickets = $baseQuery
            ->with([
                'unit:id,nama_unit',
                'subUnit:id,nama_layanan',
                'createdByAdmin:id,name,username',
                'assignedAdmin:id,name,username',
            ])
            ->orderByDesc('created_at')
            ->limit(12)
            ->get();

        $items = $tickets->map(function (Ticket $ticket) use ($viewer) {
            $snippet = $this->extractTicketSnippet($ticket->form_data);
            $canOpen = $viewer !== null
                && ($ticket->isAccessibleBy($viewer) || $viewer->hasRole(['Admin', 'admin']));

            return [
                'id' => $ticket->id,
                'formatted_id' => $ticket->formatted_id,
                'status' => $ticket->status,
                'unit_name' => $ticket->unit?->nama_unit,
                'sub_unit_name' => $ticket->subUnit?->nama_layanan,
                'snippet' => $snippet,
                'reporter_name' => $ticket->createdByAdmin?->name ?? $ticket->createdByAdmin?->username ?? '-',
                'assigned_name' => $ticket->assignedAdmin?->name ?? $ticket->assignedAdmin?->username,
                'created_at' => $this->fmt($ticket->created_at),
                'url' => $canOpen ? route('admin.tiket.show', $ticket->id) : null,
            ];
        })->values()->all();

        return ['total' => $total, 'items' => $items];
    }

    private function extractTicketSnippet(mixed $formData): ?string
    {
        if (! is_array($formData)) {
            return null;
        }

        foreach ($formData as $value) {
            if (! is_string($value)) {
                continue;
            }
            $clean = trim(strip_tags($value));
            if ($clean === '' || filter_var($clean, FILTER_VALIDATE_URL)) {
                continue;
            }

            return Str::limit($clean, 120);
        }

        return null;
    }
}
