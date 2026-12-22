<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningSchedule;
use App\Models\CleaningTask;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CleaningAreaController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $floor = trim((string) $request->query('floor', ''));

        $allAreas = CleaningArea::query()
            ->with([
                'parent:id,name',
                'schedules' => fn ($q) => $q
                    ->with([
                        'assignedAdmin:id,name,username',
                        'scheduleTasks' => fn ($st) => $st
                            ->with('task:id,name,is_active')
                            ->orderBy('sort_order')
                            ->orderBy('id'),
                    ])
                    ->orderBy('start_time')
                    ->orderBy('id'),
            ])
            ->withCount(['schedules', 'children'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $buildings = $allAreas
            ->pluck('floor_or_building')
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $areasById = $allAreas->keyBy('id');

        $filtered = $allAreas->filter(function (CleaningArea $area) use ($search, $floor, $areasById) {
            if ($floor !== '' && $area->floor_or_building !== $floor) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $scheduleText = $area->schedules
                    ->flatMap(fn (CleaningSchedule $s) => [
                        $s->title,
                        ...$s->scheduleTasks->map(fn ($st) => $st->task?->name ?? ''),
                    ])
                    ->implode(' ');

                $parentName = $area->parent_id ? ($areasById->get($area->parent_id)?->name ?? '') : '';
                $haystack = mb_strtolower(implode(' ', [
                    $area->name,
                    $area->code ?? '',
                    $area->floor_or_building ?? '',
                    $parentName,
                    $scheduleText,
                ]));

                return str_contains($haystack, $needle);
            }

            return true;
        });

        // Saat mencari, ikut sertakan node induk agar konteks gedung/lantai tetap terbaca.
        if ($search !== '') {
            $includedIds = $filtered->pluck('id')->all();
            foreach ($filtered->values() as $area) {
                $pid = $area->parent_id;
                while ($pid && ! in_array($pid, $includedIds, true) && $areasById->has($pid)) {
                    $includedIds[] = $pid;
                    $pid = $areasById->get($pid)->parent_id;
                }
            }
            $filtered = $allAreas->whereIn('id', $includedIds);
        }

        $areasPayload = $filtered->values()->map(fn (CleaningArea $area) => [
            'id' => $area->id,
            'parent_id' => $area->parent_id,
            'parent_name' => $area->parent?->name,
            'qr_token' => $area->qr_token,
            'code' => $area->code,
            'name' => $area->name,
            'full_name' => $area->full_name,
            'floor_or_building' => $area->floor_or_building,
            'description' => $area->description,
            'sort_order' => $area->sort_order,
            'is_active' => $area->is_active,
            'schedules_count' => (int) $area->schedules_count,
            'children_count' => (int) $area->children_count,
            'schedules' => $area->schedules->map(fn (CleaningSchedule $s) => [
                'id' => $s->id,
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
            ])->values()->all(),
        ])->all();

        $parentOptions = $allAreas->map(fn (CleaningArea $area) => [
            'id' => $area->id,
            'name' => $area->full_name,
            'floor_or_building' => $area->floor_or_building,
            'descendant_ids' => $area->descendantIds(),
        ])->values()->all();

        $tasks = CleaningTask::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'default_photo_required', 'is_active'])
            ->map(fn (CleaningTask $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'category' => $t->category,
                'default_photo_required' => (bool) $t->default_photo_required,
                'is_active' => (bool) $t->is_active,
            ])->values()->all();

        $obAdmins = Admin::query()
            ->role('ob', 'admin')
            ->orderBy('name')
            ->get(['id', 'name', 'username'])
            ->map(fn (Admin $a) => [
                'id' => $a->id,
                'name' => $a->name ?: $a->username,
                'username' => $a->username,
            ])->values()->all();

        return Inertia::render('Admin/Cleaning/Areas/Index', [
            'areas' => $areasPayload,
            'parentOptions' => $parentOptions,
            'floors' => $buildings,
            'tasks' => $tasks,
            'obAdmins' => $obAdmins,
            'filters' => [
                'search' => $search,
                'floor' => $floor,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:cleaning_areas,id'],
            'code' => ['nullable', 'string', 'max:50', 'unique:cleaning_areas,code'],
            'name' => ['required', 'string', 'max:150'],
            'floor_or_building' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $parentId = $validated['parent_id'] ?? null;
        $building = isset($validated['floor_or_building']) && trim($validated['floor_or_building']) !== ''
            ? trim($validated['floor_or_building'])
            : null;

        // Jika ditambahkan di bawah lantai/induk tanpa mengisi gedung, warisi nama gedung induk.
        if ($building === null && $parentId !== null) {
            $building = CleaningArea::whereKey($parentId)->value('floor_or_building');
        }

        CleaningArea::create([
            'parent_id' => $parentId,
            'code' => isset($validated['code']) && trim($validated['code']) !== '' ? strtoupper(trim($validated['code'])) : null,
            'name' => trim($validated['name']),
            'floor_or_building' => $building,
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return back()->with('success', 'Area kebersihan berhasil ditambahkan.');
    }

    public function update(Request $request, CleaningArea $area): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:cleaning_areas,id'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('cleaning_areas', 'code')->ignore($area->id)],
            'name' => ['required', 'string', 'max:150'],
            'floor_or_building' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $parentId = isset($validated['parent_id']) ? (int) $validated['parent_id'] : null;
        if ($parentId !== null) {
            if ($parentId === (int) $area->id || in_array($parentId, $area->descendantIds(), true)) {
                return back()->withErrors([
                    'parent_id' => 'Lokasi induk tidak boleh dirinya sendiri atau area turunannya.',
                ]);
            }
        }

        $building = isset($validated['floor_or_building']) && trim($validated['floor_or_building']) !== ''
            ? trim($validated['floor_or_building'])
            : null;

        if ($building === null && $parentId !== null) {
            $building = CleaningArea::whereKey($parentId)->value('floor_or_building');
        }

        $area->update([
            'parent_id' => $parentId,
            'code' => isset($validated['code']) && trim($validated['code']) !== '' ? strtoupper(trim($validated['code'])) : null,
            'name' => trim($validated['name']),
            'floor_or_building' => $building,
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $area->is_active,
        ]);

        return back()->with('success', 'Data area berhasil diperbarui.');
    }

    public function destroy(CleaningArea $area): RedirectResponse
    {
        $area->delete();

        return back()->with('success', 'Area berhasil dihapus.');
    }

    public function regenerateQr(CleaningArea $area): RedirectResponse
    {
        $area->regenerateQrToken();

        return back()->with('success', 'Token QR baru berhasil dibuat. Pastikan stiker lama diganti.');
    }

    public function printQr(Request $request): Response
    {
        $idsParam = $request->query('ids');
        $floor = trim((string) $request->query('floor', ''));

        $query = CleaningArea::query()
            ->with('parent:id,name')
            ->where('is_active', true)
            ->orderBy('floor_or_building')
            ->orderBy('sort_order')
            ->orderBy('name');

        if (is_string($idsParam) && trim($idsParam) !== '') {
            $ids = collect(explode(',', $idsParam))
                ->map(fn ($v) => (int) trim($v))
                ->filter(fn ($v) => $v > 0)
                ->unique()
                ->values()
                ->all();
            if ($ids !== []) {
                $query->whereIn('id', $ids);
            }
        } elseif ($floor !== '') {
            $query->where('floor_or_building', $floor);
        }

        $areas = $query->get()->map(fn (CleaningArea $area) => [
            'id' => $area->id,
            'name' => $area->name,
            'parent_name' => $area->parent?->name,
            'code' => $area->code,
            'floor_or_building' => $area->floor_or_building,
            'qr_token' => $area->qr_token,
        ])->values()->all();

        $floors = CleaningArea::query()
            ->where('is_active', true)
            ->whereNotNull('floor_or_building')
            ->where('floor_or_building', '!=', '')
            ->distinct()
            ->orderBy('floor_or_building')
            ->pluck('floor_or_building')
            ->values()
            ->all();

        return Inertia::render('Admin/Cleaning/Areas/PrintQr', [
            'areas' => $areas,
            'floors' => $floors,
            'selectedFloor' => $floor,
        ]);
    }
}
