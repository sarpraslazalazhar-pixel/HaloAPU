<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningSchedule;
use App\Models\CleaningTask;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CleaningScheduleController extends Controller
{
    public function index(): Response
    {
        $areas = CleaningArea::query()
            ->with('parent:id,name')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (CleaningArea $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'full_name' => $a->full_name,
                'code' => $a->code,
                'floor_or_building' => $a->floor_or_building,
                'is_active' => $a->is_active,
            ])->values()->all();

        $tasks = CleaningTask::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (CleaningTask $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'category' => $t->category,
                'description' => $t->description,
                'default_photo_required' => $t->default_photo_required,
                'sort_order' => $t->sort_order,
                'is_active' => $t->is_active,
            ])->values()->all();

        $schedules = CleaningSchedule::query()
            ->with([
                'area.parent',
                'assignedAdmin:id,name,username',
                'scheduleTasks.task',
            ])
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->map(fn (CleaningSchedule $s) => [
                'id' => $s->id,
                'cleaning_area_id' => $s->cleaning_area_id,
                'area_name' => $s->area?->full_name ?? '-',
                'area_floor' => $s->area?->floor_or_building,
                'title' => $s->title,
                'frequency' => $s->frequency,
                'days_of_week' => array_map('intval', $s->days_of_week ?? []),
                'days_of_month' => array_map('intval', $s->days_of_month ?? []),
                'start_time' => Carbon::parse($s->start_time)->format('H:i'),
                'deadline_time' => Carbon::parse($s->deadline_time)->format('H:i'),
                'max_duration_minutes' => $s->max_duration_minutes,
                'assigned_admin_id' => $s->assigned_admin_id,
                'assigned_admin_name' => $s->assignedAdmin?->name ?? $s->assignedAdmin?->username,
                'is_active' => $s->is_active,
                'notes' => $s->notes,
                'tasks' => $s->scheduleTasks
                    ->filter(fn ($st) => $st->task !== null)
                    ->map(fn ($st) => [
                        'id' => $st->cleaning_task_id,
                        'name' => $st->task->name,
                        'is_active' => (bool) $st->task->is_active,
                        'is_required' => (bool) $st->is_required,
                        'sort_order' => (int) $st->sort_order,
                    ])->values()->all(),
            ])->values()->all();

        $obAdmins = Admin::query()
            ->cleaningWorkers()
            ->orderBy('name')
            ->get(['id', 'name', 'username'])
            ->map(fn (Admin $a) => [
                'id' => $a->id,
                'name' => $a->name ?: $a->username,
                'username' => $a->username,
            ])->values()->all();

        return Inertia::render('Admin/Cleaning/Schedules/Index', [
            'schedules' => $schedules,
            'areas' => $areas,
            'tasks' => $tasks,
            'obAdmins' => $obAdmins,
        ]);
    }

    // ───────────────────────── Master Tugas ─────────────────────────

    public function storeTask(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'default_photo_required' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        CleaningTask::create([
            'name' => trim($validated['name']),
            'category' => isset($validated['category']) && trim($validated['category']) !== '' ? trim($validated['category']) : null,
            'description' => $validated['description'] ?? null,
            'default_photo_required' => (bool) ($validated['default_photo_required'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return back()->with('success', 'Master tugas kebersihan berhasil ditambahkan.');
    }

    /** Pembuatan cepat master tugas (JSON) dari modal Atur Tugas di halaman Area. */
    public function quickStoreTask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:60'],
        ]);

        $name = trim($validated['name']);
        $existing = CleaningTask::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($existing) {
            if (! $existing->is_active) {
                $existing->update(['is_active' => true]);
            }

            return response()->json([
                'created' => false,
                'task' => [
                    'id' => $existing->id,
                    'name' => $existing->name,
                    'category' => $existing->category,
                    'default_photo_required' => (bool) $existing->default_photo_required,
                    'is_active' => true,
                ],
            ]);
        }

        $task = CleaningTask::create([
            'name' => $name,
            'category' => isset($validated['category']) && trim($validated['category']) !== '' ? trim($validated['category']) : null,
            'default_photo_required' => false,
            'sort_order' => (int) CleaningTask::max('sort_order') + 1,
            'is_active' => true,
        ]);

        return response()->json([
            'created' => true,
            'task' => [
                'id' => $task->id,
                'name' => $task->name,
                'category' => $task->category,
                'default_photo_required' => (bool) $task->default_photo_required,
                'is_active' => (bool) $task->is_active,
            ],
        ], 201);
    }

    public function updateTask(Request $request, CleaningTask $task): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'default_photo_required' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $task->update([
            'name' => trim($validated['name']),
            'category' => isset($validated['category']) && trim($validated['category']) !== '' ? trim($validated['category']) : null,
            'description' => $validated['description'] ?? null,
            'default_photo_required' => (bool) ($validated['default_photo_required'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $task->is_active,
        ]);

        return back()->with('success', 'Master tugas berhasil diperbarui.');
    }

    public function destroyTask(CleaningTask $task): RedirectResponse
    {
        $task->delete();

        return back()->with('success', 'Master tugas berhasil dihapus.');
    }

    // ───────────────────────── Jadwal Fleksibel ─────────────────────────

    public function storeSchedule(Request $request): RedirectResponse
    {
        $validated = $this->validateSchedule($request);

        DB::transaction(function () use ($validated) {
            $schedule = CleaningSchedule::create($this->extractScheduleAttributes($validated));
            $this->syncTasks($schedule, $validated['tasks']);
        });

        return back()->with('success', 'Jadwal kebersihan berhasil dibuat.');
    }

    public function updateSchedule(Request $request, CleaningSchedule $schedule): RedirectResponse
    {
        $validated = $this->validateSchedule($request);

        DB::transaction(function () use ($schedule, $validated) {
            $schedule->update($this->extractScheduleAttributes($validated));
            $this->syncTasks($schedule, $validated['tasks']);
        });

        return back()->with('success', 'Jadwal kebersihan berhasil diperbarui.');
    }

    public function toggleSchedule(CleaningSchedule $schedule): RedirectResponse
    {
        $schedule->update(['is_active' => ! $schedule->is_active]);

        return back()->with('success', $schedule->is_active ? 'Jadwal diaktifkan.' : 'Jadwal dinonaktifkan.');
    }

    public function destroySchedule(CleaningSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return back()->with('success', 'Jadwal kebersihan berhasil dihapus.');
    }

    /** @return array<string, mixed> */
    private function validateSchedule(Request $request): array
    {
        return $request->validate([
            'cleaning_area_id' => ['required', 'integer', 'exists:cleaning_areas,id'],
            'title' => ['required', 'string', 'max:100'],
            'frequency' => ['required', Rule::in([
                CleaningSchedule::FREQ_DAILY,
                CleaningSchedule::FREQ_WEEKLY,
                CleaningSchedule::FREQ_MONTHLY,
            ])],
            'days_of_week' => ['exclude_unless:frequency,weekly', 'required', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'min:1', 'max:7'],
            'days_of_month' => ['exclude_unless:frequency,monthly', 'required', 'array', 'min:1'],
            'days_of_month.*' => ['integer', 'min:1', 'max:31'],
            'start_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'deadline_time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'max_duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'assigned_admin_id' => ['nullable', 'integer', 'exists:admins,id'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'tasks' => ['required', 'array', 'min:1'],
            'tasks.*.cleaning_task_id' => ['required', 'integer', 'exists:cleaning_tasks,id', 'distinct'],
            'tasks.*.is_required' => ['nullable', 'boolean'],
        ], [
            'days_of_week.required_if' => 'Pilih minimal satu hari aktif untuk jadwal mingguan.',
            'days_of_month.required_if' => 'Pilih minimal satu tanggal aktif untuk jadwal bulanan.',
            'tasks.required' => 'Pilih minimal satu tugas pada jadwal ini.',
            'tasks.min' => 'Pilih minimal satu tugas pada jadwal ini.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function extractScheduleAttributes(array $validated): array
    {
        $freq = $validated['frequency'];

        return [
            'cleaning_area_id' => (int) $validated['cleaning_area_id'],
            'title' => trim($validated['title']),
            'frequency' => $freq,
            'days_of_week' => $freq === CleaningSchedule::FREQ_WEEKLY
                ? collect($validated['days_of_week'] ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all()
                : null,
            'days_of_month' => $freq === CleaningSchedule::FREQ_MONTHLY
                ? collect($validated['days_of_month'] ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all()
                : null,
            'start_time' => $this->normalizeTime((string) $validated['start_time']),
            'deadline_time' => $this->normalizeTime((string) $validated['deadline_time']),
            'max_duration_minutes' => isset($validated['max_duration_minutes']) && $validated['max_duration_minutes'] !== ''
                ? (int) $validated['max_duration_minutes']
                : null,
            'assigned_admin_id' => ! empty($validated['assigned_admin_id']) ? (int) $validated['assigned_admin_id'] : null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
            'notes' => $validated['notes'] ?? null,
        ];
    }

    private function normalizeTime(string $time): string
    {
        $time = trim($time);

        return strlen($time) === 5 ? $time.':00' : $time;
    }

    /** @param array<int, array{cleaning_task_id: int, is_required?: bool}> $tasks */
    private function syncTasks(CleaningSchedule $schedule, array $tasks): void
    {
        $schedule->scheduleTasks()->delete();

        foreach (array_values($tasks) as $index => $task) {
            $schedule->scheduleTasks()->create([
                'cleaning_task_id' => (int) $task['cleaning_task_id'],
                'sort_order' => $index,
                'is_required' => array_key_exists('is_required', $task) ? (bool) $task['is_required'] : true,
            ]);
        }
    }
}
