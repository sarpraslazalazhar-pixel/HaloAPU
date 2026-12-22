<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Models\CleaningLogAttachment;
use App\Models\CleaningSchedule;
use App\Services\CleaningScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class CleaningController extends Controller
{
    private const REPORTER_ROLES = ['ob_report', 'superadmin', 'Super Admin', 'super_admin'];

    public function __construct(private readonly CleaningScheduleService $service) {}

    private function isOb(Admin $admin): bool
    {
        return $admin->hasRole('ob');
    }

    private function isReporter(Admin $admin): bool
    {
        return $admin->hasRole(self::REPORTER_ROLES);
    }

    private function forbidden(string $message = 'Akses ditolak.'): JsonResponse
    {
        return response()->json(['message' => $message, 'error_code' => 'FORBIDDEN'], 403);
    }

    /**
     * Pindai QR ruangan. OB mendapat mode checklist; Admin lain hanya info read-only.
     */
    public function scan(Request $request): JsonResponse
    {
        $admin = $request->user();

        $validated = $request->validate([
            'qr_token' => 'required|uuid',
            'schedule_id' => 'nullable|integer',
        ]);

        $area = CleaningArea::with('parent')->where('qr_token', strtolower($validated['qr_token']))->first();
        if (! $area || ! $area->is_active) {
            return response()->json(['message' => 'QR Code tidak dikenali atau ruangan nonaktif.', 'error_code' => 'AREA_NOT_FOUND'], 404);
        }

        $subAreas = $area->children()->where('is_active', true)->get()->map(fn (CleaningArea $child) => [
            'area' => $this->service->areaPayload($child),
            'last_cleaning' => ($log = $this->service->lastCompletedPayload($child)) ? $this->summarizeLast($log) : null,
        ])->values()->all();

        if (! $this->isOb($admin)) {
            return response()->json(['data' => [
                'mode' => 'readonly',
                'can_submit' => false,
                'area' => $this->service->areaPayload($area),
                'last_cleaning' => $this->service->lastCompletedPayload($area),
                'sub_areas' => $subAreas,
            ]]);
        }

        $today = $this->service->now()->startOfDay();
        $schedules = $this->service->resolveActiveSchedulesForDate($today, $area->id, $admin->id);
        $logs = CleaningLog::whereIn('cleaning_schedule_id', $schedules->pluck('id'))
            ->whereDate('scheduled_date', $today->toDateString())
            ->get()->keyBy('cleaning_schedule_id');

        $selected = null;
        if (! empty($validated['schedule_id'])) {
            $selected = $schedules->firstWhere('id', (int) $validated['schedule_id']);
        } elseif ($schedules->count() === 1) {
            $selected = $schedules->first();
        }

        $activeLog = $selected ? $this->service->startScanSession($admin, $selected, $today) : null;

        return response()->json(['data' => [
            'mode' => 'checklist',
            'can_submit' => $schedules->isNotEmpty(),
            'area' => $this->service->areaPayload($area),
            'sub_areas' => $subAreas,
            'active_schedules' => $schedules->map(
                fn (CleaningSchedule $s) => $this->service->schedulePayload($s, $today, $logs->get($s->id))
            )->values()->all(),
            'selected_schedule' => $selected ? $this->service->schedulePayload($selected, $today, $activeLog) : null,
            'active_log' => $activeLog ? $this->service->logPayload($activeLog, true) : null,
        ]]);
    }

    /** @param array<string, mixed> $log */
    private function summarizeLast(array $log): array
    {
        return [
            'status' => $log['status'],
            'completed_at' => $log['completed_at'],
            'duration_seconds' => $log['duration_seconds'],
            'ob' => $log['ob'],
        ];
    }

    /** Kirim hasil checklist (khusus OB). */
    public function submit(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $this->isOb($admin)) {
            return $this->forbidden('Hanya petugas OB yang dapat mengirim hasil kebersihan.');
        }

        foreach (['items', 'photo_task_ids'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => json_decode($request->input($field), true) ?? []]);
            }
        }

        $dateTime = 'nullable|date_format:Y-m-d H:i:s';
        $validated = $request->validate([
            'cleaning_area_id' => 'required|integer|exists:cleaning_areas,id',
            'cleaning_schedule_id' => 'required|integer|exists:cleaning_schedules,id',
            'scheduled_date' => 'required|date_format:Y-m-d|after_or_equal:yesterday|before_or_equal:today',
            'client_submission_id' => 'required|string|max:64',
            'scanned_at' => $dateTime,
            'completed_at' => $dateTime,
            'is_offline_submission' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array',
            'items.*.cleaning_task_id' => 'required|integer',
            'items.*.is_checked' => 'required|boolean',
            'items.*.checked_at' => $dateTime,
            'items.*.notes' => 'nullable|string|max:500',
            'photos' => 'nullable|array',
            'photos.*' => 'file|mimetypes:image/webp,image/avif|extensions:webp,avif|max:'.config('cleaning.photo_max_kb'),
            'photo_task_ids' => 'nullable|array',
            'photo_task_ids.*' => 'nullable|integer',
        ], [
            'photos.*.mimetypes' => 'Foto harus berformat WebP atau AVIF.',
            'photos.*.extensions' => 'Foto harus berformat WebP atau AVIF.',
            'photos.*.max' => 'Ukuran foto maksimal '.round(config('cleaning.photo_max_kb') / 1024).' MB.',
        ]);

        $schedule = CleaningSchedule::active()->findOrFail($validated['cleaning_schedule_id']);

        if ((int) $schedule->cleaning_area_id !== (int) $validated['cleaning_area_id']) {
            return response()->json(['message' => 'Jadwal tidak sesuai dengan ruangan.'], 422);
        }
        if ($schedule->assigned_admin_id && (int) $schedule->assigned_admin_id !== (int) $admin->id) {
            return $this->forbidden('Jadwal ini ditugaskan kepada petugas lain.');
        }

        [$log, $replay] = $this->service->submitChecklist(
            $admin,
            $schedule,
            $validated,
            $request->file('photos', []),
            $validated['photo_task_ids'] ?? []
        );

        return response()->json([
            'data' => $this->service->logPayload($log, true),
            'idempotent_replay' => $replay,
            'message' => 'Hasil kebersihan berhasil dikirim.',
        ], $replay ? 200 : 201);
    }

    /** Jadwal & progres OB hari ini (khusus OB). */
    public function myToday(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $this->isOb($admin)) {
            return $this->forbidden();
        }

        $validated = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $date = isset($validated['date'])
            ? Carbon::createFromFormat('Y-m-d', $validated['date'], $this->service->tz())
            : null;

        return response()->json(['data' => $this->service->buildMyTodayPayload($admin, $date)]);
    }

    /** Monitoring harian (ob_report & superadmin). */
    public function monitor(Request $request): JsonResponse
    {
        if (! $this->isReporter($request->user())) {
            return $this->forbidden();
        }

        $filters = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'status' => 'nullable|in:in_progress,completed_on_time,completed_late,missed',
            'area_id' => 'nullable|integer',
            'ob_admin_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
        ]);

        return response()->json(['data' => $this->service->buildMonitorData($filters, true)]);
    }

    /** Streaming foto bukti privat. */
    public function streamAttachment(Request $request, int $id): Response
    {
        $admin = $request->user();
        $attachment = CleaningLogAttachment::with('log')->find($id);

        if (! $attachment) {
            return response()->json(['message' => 'Foto tidak ditemukan.'], 404);
        }

        $isOwner = $this->isOb($admin) && (int) $attachment->log?->ob_admin_id === (int) $admin->id;
        if (! $this->isReporter($admin) && ! $isOwner) {
            return $this->forbidden();
        }

        $baseDir = trim((string) config('cleaning.storage_dir', 'cleaning'), '/').'/';
        $path = $attachment->file_path;
        if (! str_starts_with($path, $baseDir) || str_contains($path, '..')) {
            return response()->json(['message' => 'Foto tidak ditemukan.'], 404);
        }

        $disk = Storage::disk($attachment->disk);
        if (! $disk->exists($path)) {
            return response()->json(['message' => 'Foto tidak ditemukan.'], 404);
        }

        return $disk->response($path, basename($path), [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], 'inline');
    }
}
