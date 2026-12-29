<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LaporanKebersihanObExport;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\CleaningArea;
use App\Models\CleaningLogAttachment;
use App\Services\CleaningScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class CleaningMonitorController extends Controller
{
    public function __construct(private readonly CleaningScheduleService $service) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'status' => 'nullable|in:in_progress,completed_on_time,completed_late,missed,pending',
            'floor' => 'nullable|string|max:100',
            'area_id' => 'nullable|integer',
            'ob_admin_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
        ]);

        // Filter tabel log hanya mendukung status log (pending tidak tersimpan di cleaning_logs).
        $logFilters = $filters;
        if (($logFilters['status'] ?? null) === 'pending') {
            $logFilters['status'] = null;
        }

        $monitor = $this->service->buildMonitorData($logFilters, true);
        $admin = auth('admin')->user();
        $board = $this->service->buildDailyBoardData($filters, $admin, true);

        // Gunakan route web (auth:admin session) untuk pratinjau foto di browser.
        $monitor['items'] = collect($monitor['items'])->map(function (array $item) {
            if (! empty($item['attachments'])) {
                $item['attachments'] = collect($item['attachments'])->map(fn (array $att) => [
                    ...$att,
                    'url' => route('admin.cleaning.attachments.stream', $att['id']),
                ])->values()->all();
            }

            return $item;
        })->values()->all();

        $allAreas = CleaningArea::query()
            ->with('parent:id,name')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $areas = $allAreas->map(fn (CleaningArea $a) => [
            'id' => $a->id,
            'name' => $a->full_name,
            'floor_or_building' => $a->floor_or_building,
        ])->values()->all();

        $floors = $allAreas
            ->pluck('floor_or_building')
            ->filter(fn ($v) => is_string($v) && trim($v) !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $obAdmins = Admin::query()
            ->cleaningWorkers()
            ->orderBy('name')
            ->get(['id', 'name', 'username'])
            ->map(fn (Admin $a) => [
                'id' => $a->id,
                'name' => $a->name ?: $a->username,
            ])->values()->all();

        return Inertia::render('Admin/Cleaning/Monitor/Index', [
            'summary' => $monitor['summary'],
            'logs' => $monitor['items'],
            'board' => $board,
            'filters' => [
                ...$monitor['filters'],
                'floor' => $filters['floor'] ?? null,
                'status' => $filters['status'] ?? null,
            ],
            'areas' => $areas,
            'floors' => $floors,
            'obAdmins' => $obAdmins,
        ]);
    }

    public function export(Request $request)
    {
        $filters = $request->validate([
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'status' => 'nullable|in:in_progress,completed_on_time,completed_late,missed',
            'area_id' => 'nullable|integer',
            'ob_admin_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
        ]);

        $admin = auth('admin')->user();
        $filename = 'laporan-kebersihan-ob-'.$this->service->now()->format('Ymd-His').'.xlsx';

        return Excel::download(
            new LaporanKebersihanObExport($filters, $admin, $this->service),
            $filename
        );
    }

    public function streamAttachment(int $attachment): HttpResponse
    {
        $record = CleaningLogAttachment::findOrFail($attachment);

        $baseDir = trim((string) config('cleaning.storage_dir', 'cleaning'), '/').'/';
        $path = $record->file_path;
        if (! str_starts_with($path, $baseDir) || str_contains($path, '..')) {
            abort(404);
        }

        $disk = Storage::disk($record->disk);
        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, basename($path), [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], 'inline');
    }
}
