<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Events\ActiveAssignedTicketChanged;
use App\Models\Admin;
use App\Models\Csat;
use App\Models\FormField;
use App\Models\OrgDivisi;
use App\Models\OrgUnit;
use App\Models\SubUnit;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use App\Models\Unit;
use App\Notifications\BrowserNotification;
use App\Notifications\TicketRatedAdminNotification;
use App\Notifications\TicketStatusUpdatedNotification;
use App\Services\AdminTicketCreator;
use App\Services\BookingService;
use App\Services\DocumentContentService;
use App\Services\EquipmentLoanService;
use App\Services\FormFieldDateValidator;
use App\Services\SlaCalculator;
use App\Services\SparcIntegrationService;
use App\Services\TicketChatBridgeService;
use App\Services\TicketFormEditor;
use App\Services\TicketSlaSchedule;
use App\Services\TicketStatusService;
use App\Services\TicketWorkQueue;
use App\Support\UploadValidation;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $state = $this->buildTicketListState($request, forPoll: false);
        $admin = $state['admin'];

        return Inertia::render('Admin/Tiketing/Index', [
            'tickets' => $state['tickets'],
            'filters' => $request->only(['unit_id', 'sub_unit_id', 'status', 'date_from', 'date_to', 'divisi_id', 'org_unit_id', 'search', 'assignment', 'loan_stage']),
            'units' => fn () => Unit::aktif()->select('id', 'nama_unit')->orderBy('nama_unit')->get(),
            'divisiList' => fn () => OrgDivisi::select('id', 'nama_divisi')->orderBy('nama_divisi')->get(),
            'orgUnitList' => fn () => OrgUnit::select('id', 'nama_unit_organisasi')->orderBy('nama_unit_organisasi')->get(),
            'operators' => fn () => $this->resolveVisibleOperators($admin),
            'currentTab' => $state['tab'],
            'canViewEquipmentLoans' => $state['canViewEquipmentLoans'],
            'isEquipmentLoanManager' => $state['isEquipmentLoanManager'],
            'isPersonalFacilityTab' => $state['isPersonalFacilityTab'],
            'myPendingReturnCount' => $state['myPendingReturnCount'],
            'loanStage' => $state['loanStage'],
            'loanStageCounts' => $state['loanStageCounts'],
            'canBulkCreate' => $admin->hasRole(['Admin', 'superadmin', 'Super Admin']),
            'operatorLoads' => $state['operatorLoads'],
            'assignedToMeCount' => $state['assignedToMeCount'],
            'tabCounts' => $state['tabCounts'],
            'pollSignature' => $state['pollSignature'],
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $state = $this->buildTicketListState($request, forPoll: true);

        return response()
            ->json([
                'signature' => $state['pollSignature'],
                'tab_counts' => $state['tabCounts'],
                'total' => $state['total'],
                'latest_ticket_id' => $state['latestTicketId'],
            ])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTicketListState(Request $request, bool $forPoll): array
    {
        TicketWorkQueue::syncOpenWorkHoursThrottled();

        $admin = auth('admin')->user();
        $isEquipmentLoanManager = EquipmentLoanService::isLoanManager($admin);
        $isPersonalFacilityTab = EquipmentLoanService::usesPersonalFacilityTab($admin);
        $canViewEquipmentLoans = EquipmentLoanService::canViewLoanTab($admin);
        $requestedTab = $request->input('tab');
        $tab = in_array($requestedTab, ['masuk', 'saya_ajukan', 'peminjaman_alat'], true)
            ? $requestedTab
            : 'masuk';
        if ($tab === 'peminjaman_alat' && ! $canViewEquipmentLoans) {
            $tab = 'masuk';
        }

        $activeStatuses = ['open', 'on_proses', 'pending', 'need_revision'];
        $assignment = $request->input('assignment');
        $loanStage = null;
        $loanStageCounts = [];
        $page = max(1, (int) LengthAwarePaginator::resolveCurrentPage());
        $perPage = 10;
        $tickets = null;
        $total = 0;
        $latestTicketId = null;
        $pageSignatureRows = [];

        if ($tab === 'peminjaman_alat') {
            $loanBaseQuery = EquipmentLoanService::scopeVisibleFacilityTabTicketsForAdmin(Ticket::query(), $admin)
                ->whereNotIn('tickets.status', ['reject', 'dibatalkan']);

            $this->applyTicketListFilters($loanBaseQuery, $request, includeSearchBooking: true);

            $assignedToMeCount = (clone $loanBaseQuery)
                ->where('tickets.assigned_admin_id', $admin->id)
                ->count();

            $this->applyAssignmentFilter($loanBaseQuery, $assignment, $admin);

            $now = Carbon::now();
            $loanStageCounts = EquipmentLoanService::computeFacilityTabStageCounts(
                $loanBaseQuery,
                $isPersonalFacilityTab,
                $now,
            );

            $requestedStage = $request->input('loan_stage');
            $loanStage = in_array($requestedStage, ['aktif', 'menunggu_konfirmasi', 'menunggu_diserahkan', 'sedang_dipinjam', 'dikembalikan', 'semua'], true)
                ? $requestedStage
                : 'aktif';

            $loanQuery = EquipmentLoanService::applyFacilityTabStageFilter(
                clone $loanBaseQuery,
                $loanStage,
                $isPersonalFacilityTab,
                $now,
            )->with([
                'user.divisi',
                'createdByAdmin',
                'unit',
                'subUnit.formFields',
                'slaTracking',
                'assignedAdmin',
                'diserahkanOlehAdmin:id,name,username',
                'penerimaAlatUser:id,name,username',
                'diterimaKembaliOlehAdmin:id,name,username',
                'logs' => fn ($q) => $q->whereIn('aksi', ['alat_diserahkan', 'pengajuan_kembali_alat', 'alat_dikembalikan'])->with('attachments'),
                'booking:id,ticket_id,tipe,nama_aset,status,tanggal_mulai,tanggal_selesai,updated_at',
                'csat:id,ticket_id,rating,komentar',
            ]);

            $loanItems = $loanQuery->get()->map(function (Ticket $t) use ($now, $admin): Ticket {
                $isLoan = EquipmentLoanService::isLoanTicket($t);
                $t->setAttribute('is_equipment_loan', $isLoan);

                if ($isLoan) {
                    $summary = EquipmentLoanService::extractLoanSummary($t, $now);
                    $loanAttachments = EquipmentLoanService::extractLoanAttachments($t);
                    $isFinished = EquipmentLoanService::isFinishedStatus($t->status);
                    $canManageLoan = EquipmentLoanService::canManageLoanTicket($t, $admin);

                    $t->setAttribute('loan_summary', $summary);
                    $t->setAttribute('lampiran_serah_count', count($loanAttachments['serah']));
                    $t->setAttribute('lampiran_pengajuan_kembali_count', count($loanAttachments['pengajuan_kembali']));
                    $t->setAttribute('lampiran_kembali_count', count($loanAttachments['kembali']));
                    $t->setAttribute('can_serahkan', $canManageLoan && $isFinished && $t->diserahkan_at === null && $t->dikembalikan_at === null);
                    $t->setAttribute('can_kembalikan', $canManageLoan && $isFinished && $t->dikembalikan_at === null);
                    $t->setAttribute('can_lapor_kembali', EquipmentLoanService::canReportReturn($t, $admin));
                    $t->setAttribute('is_my_loan', EquipmentLoanService::isBorrowedByAdmin($t, $admin));
                    $t->setAttribute('needs_my_return', EquipmentLoanService::needsPersonalReturn($t, $admin));
                } else {
                    $t->setAttribute('loan_summary', null);
                    $t->setAttribute('can_serahkan', false);
                    $t->setAttribute('can_kembalikan', false);
                    $t->setAttribute('can_lapor_kembali', false);
                    $t->setAttribute('is_my_loan', false);
                    $t->setAttribute('needs_my_return', false);
                }

                $t->setAttribute('booking_summary', BookingService::extractBookingSummary($t, $admin, $now));
                $t->setAttribute('can_finish_booking_early', BookingService::canFinishEarly($t, $admin, $now));
                $t->unsetRelation('logs');

                return $t;
            });

            $sortedLoanItems = EquipmentLoanService::sortFacilityTabTickets(
                $loanItems,
                $loanStage,
                $admin,
                $now,
            );

            $total = $sortedLoanItems->count();
            $latestTicketId = $sortedLoanItems->first()?->id ? (int) $sortedLoanItems->first()->id : null;
            $pageItems = $sortedLoanItems->slice(($page - 1) * $perPage, $perPage)->values();

            $pageSignatureRows = $pageItems->map(fn (Ticket $t): string => $this->formatTicketRowSignature($t))->all();

            if (! $forPoll) {
                $tickets = (new LengthAwarePaginator(
                    $pageItems,
                    $total,
                    $perPage,
                    $page,
                    ['path' => $request->url()]
                ))->withQueryString();
            }
        } else {
            $query = Ticket::query();

            if ($tab === 'saya_ajukan') {
                $query->submittedBy($admin);
            } else {
                // Tiket yang diajukan admin sendiri tetap harus terlihat di sini.
                $query->accessibleBy($admin);
            }

            $this->applyTicketListFilters($query, $request, includeSearchBooking: false);

            if ($request->filled('status')) {
                $statuses = is_array($request->status) ? $request->status : [$request->status];
                $query->whereIn('status', $statuses);
            } elseif ($tab === 'masuk') {
                $query->whereIn('status', $activeStatuses);
            }

            $assignedToMeCount = (clone $query)
                ->where('tickets.assigned_admin_id', $admin->id)
                ->count();

            $this->applyAssignmentFilter($query, $assignment, $admin);

            $orderedQuery = (clone $query)
                ->orderByDesc('tickets.created_at')
                ->orderByDesc('tickets.id');

            if ($forPoll) {
                $total = (clone $query)->count();
                $latestTicketId = (clone $orderedQuery)->limit(1)->value('tickets.id');
                $latestTicketId = $latestTicketId !== null ? (int) $latestTicketId : null;

                $pageItems = $orderedQuery
                    ->with([
                        'booking:id,ticket_id,status,updated_at',
                        'csat:id,ticket_id,rating',
                    ])
                    ->offset(($page - 1) * $perPage)
                    ->limit($perPage)
                    ->get([
                        'tickets.id',
                        'tickets.status',
                        'tickets.assigned_admin_id',
                        'tickets.priority',
                        'tickets.assignment_queued_at',
                        'tickets.updated_at',
                        'tickets.diserahkan_at',
                        'tickets.pengembalian_diajukan_at',
                        'tickets.dikembalikan_at',
                    ]);

                $pageSignatureRows = $pageItems->map(fn (Ticket $t): string => $this->formatTicketRowSignature($t))->all();
            } else {
                $tickets = $orderedQuery
                    ->with([
                        'user.divisi',
                        'createdByAdmin',
                        'unit',
                        'subUnit',
                        'slaTracking',
                        'assignedAdmin',
                        'booking:id,ticket_id,tipe,nama_aset,status,tanggal_mulai,tanggal_selesai,updated_at',
                        'csat:id,ticket_id,rating,komentar',
                    ])
                    ->paginate($perPage)
                    ->withQueryString();

                $total = $tickets->total();
                $latestTicketId = $page === 1
                    ? ($tickets->getCollection()->first()?->id ? (int) $tickets->getCollection()->first()->id : null)
                    : ((clone $orderedQuery)->limit(1)->value('tickets.id') !== null ? (int) (clone $orderedQuery)->limit(1)->value('tickets.id') : null);

                $now = Carbon::now();
                $tickets->getCollection()->each(function (Ticket $t) use ($admin, $tab, $now): void {
                    if ($tab === 'saya_ajukan') {
                        $t->setAttribute('can_cancel', $t->canBeCancelledByAdmin($admin, isCreatorOverride: true));
                    }

                    $t->setAttribute('can_finish_booking_early', BookingService::canFinishEarly($t, $admin, $now));
                });

                $pageSignatureRows = $tickets->getCollection()
                    ->map(fn (Ticket $t): string => $this->formatTicketRowSignature($t))
                    ->all();
            }
        }

        $activeCount = fn ($scope) => Ticket::query()->$scope($admin)->whereIn('status', $activeStatuses)->count();
        $tabCounts = [
            'masuk' => $activeCount('accessibleBy'),
            'saya_ajukan' => $activeCount('submittedBy'),
            'peminjaman_alat' => $canViewEquipmentLoans
                ? EquipmentLoanService::countActiveFacilityTabForAdmin($admin)
                : 0,
        ];

        $myPendingReturnCount = EquipmentLoanService::scopeBorrowedByAdmin(Ticket::query(), $admin)
            ->whereIn(DB::raw('LOWER(tickets.status)'), Ticket::WORKLOAD_FINISHED_STATUSES)
            ->whereNotNull('diserahkan_at')
            ->whereNull('dikembalikan_at')
            ->count();

        $workHoursOpen = (new SlaCalculator)->workingHoursState(Carbon::now())['is_open'];

        $loadBaseQuery = Ticket::query()
            ->accessibleBy($admin)
            ->whereIn('status', $activeStatuses)
            ->whereNotNull('assigned_admin_id');

        $loadSignatureRows = (clone $loadBaseQuery)
            ->orderBy('tickets.id')
            ->get([
                'tickets.id',
                'tickets.assigned_admin_id',
                'tickets.status',
                'tickets.priority',
                'tickets.assignment_queued_at',
                'tickets.assignment_resume_status',
                'tickets.work_hours_resume_status',
                'tickets.updated_at',
            ])
            ->map(fn (Ticket $t): string => implode('|', [
                $t->id,
                $t->assigned_admin_id ?? '',
                $t->status ?? '',
                $t->priority ?? '',
                $t->assignment_queued_at?->toIso8601String() ?? '',
                $t->assignment_resume_status ?? '',
                $t->work_hours_resume_status ?? '',
                $t->updated_at?->toIso8601String() ?? '',
            ]))
            ->all();

        $operatorLoads = collect();
        if (! $forPoll) {
            $canSeeQueues = $admin->hasRole(['superadmin', 'Super Admin', 'super_admin', 'Superadmin'])
                || $admin->isCoordinator()
                || $admin->hasPermissionTo('akses-assign-operator');

            $operatorLoads = $loadBaseQuery
                ->with(['assignedAdmin:id,name,username', 'subUnit:id,nama_layanan'])
                ->get([
                    'id',
                    'assigned_admin_id',
                    'status',
                    'priority',
                    'sub_unit_id',
                    'assignment_queued_at',
                    'assignment_resume_status',
                    'work_hours_resume_status',
                    'created_at',
                ])
                ->groupBy('assigned_admin_id')
                ->map(function ($rows) use ($canSeeQueues, $workHoursOpen) {
                    $isQueued = fn ($t): bool => $t->status === 'pending'
                        && $t->assignment_queued_at !== null
                        && $t->assignment_resume_status !== null;

                    $working = $rows->whereIn('status', TicketWorkQueue::ACTIVE_STATUSES)->values();
                    $queued = $rows->filter($isQueued)
                        ->sortBy(fn ($t) => [
                            $t->priority === 'Urgen' ? 0 : 1,
                            (string) $t->assignment_queued_at,
                            (string) $t->created_at,
                            (int) $t->id,
                        ])
                        ->values();
                    $paused = $rows->filter(fn ($t) => $t->status === 'pending')
                        ->reject($isQueued)
                        ->sortBy(fn ($t) => [
                            $t->work_hours_resume_status !== null ? 0 : 1,
                            $t->priority === 'Urgen' ? 0 : 1,
                            (string) $t->created_at,
                            (int) $t->id,
                        ])
                        ->values();

                    $mapRow = fn ($t, ?int $position) => [
                        'id' => (int) $t->id,
                        'formatted_id' => $t->formatted_id,
                        'service' => $t->subUnit?->nama_layanan ?? 'Layanan tidak tersedia',
                        'status' => $t->status,
                        'urgent' => $t->priority === 'Urgen',
                        'position' => $position,
                        'is_work_hours_paused' => $position === null && $t->work_hours_resume_status !== null,
                        'is_manual_pending' => $position === null && $t->status === 'pending' && $t->work_hours_resume_status === null,
                        'waiting_for_work_hours' => $position !== null && ! $workHoursOpen,
                    ];

                    return [
                        'admin_id' => (int) $rows->first()->assigned_admin_id,
                        'name' => $rows->first()->assignedAdmin?->name ?? $rows->first()->assignedAdmin?->username ?? 'Petugas',
                        'total' => $rows->count(),
                        'working' => $working->count(),
                        'paused' => $paused->count(),
                        'queued' => $queued->count(),
                        'work_hours_open' => $workHoursOpen,
                        'tickets' => $canSeeQueues
                            ? $working->map(fn ($t) => $mapRow($t, null))
                                ->concat($queued->map(fn ($t, $i) => $mapRow($t, $i + 1)))
                                ->concat($paused->map(fn ($t) => $mapRow($t, null)))
                                ->values()->all()
                            : [],
                    ];
                })
                ->sortBy('name')
                ->values();
        }

        $pollSignature = sha1((string) json_encode([
            'tab' => $tab,
            'loan_stage' => $loanStage,
            'page' => $page,
            'total' => $total,
            'tab_counts' => $tabCounts,
            'assigned_to_me_count' => $assignedToMeCount,
            'loan_stage_counts' => $loanStageCounts,
            'my_pending_return_count' => $myPendingReturnCount,
            'work_hours_open' => $workHoursOpen,
            'page_rows' => $pageSignatureRows,
            'loads' => $loadSignatureRows,
        ]));

        return [
            'admin' => $admin,
            'tab' => $tab,
            'tickets' => $tickets,
            'total' => $total,
            'latestTicketId' => $latestTicketId,
            'canViewEquipmentLoans' => $canViewEquipmentLoans,
            'isEquipmentLoanManager' => $isEquipmentLoanManager,
            'isPersonalFacilityTab' => $isPersonalFacilityTab,
            'myPendingReturnCount' => $myPendingReturnCount,
            'loanStage' => $loanStage,
            'loanStageCounts' => $loanStageCounts,
            'operatorLoads' => $operatorLoads,
            'assignedToMeCount' => $assignedToMeCount,
            'tabCounts' => $tabCounts,
            'pollSignature' => $pollSignature,
        ];
    }

    private function applyTicketListFilters($query, Request $request, bool $includeSearchBooking): void
    {
        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->unit_id);
        }
        if ($request->filled('sub_unit_id')) {
            $query->where('sub_unit_id', $request->sub_unit_id);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('divisi_id')) {
            $query->where('divisi_id', $request->divisi_id);
        }
        if ($request->filled('org_unit_id')) {
            $query->where('org_unit_id', $request->org_unit_id);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search, $includeSearchBooking) {
                $q->where('tickets.id', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('username', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhereHas('subUnit', fn ($s) => $s->where('nama_layanan', 'like', "%{$search}%"));

                if ($includeSearchBooking) {
                    $q->orWhereHas('createdByAdmin', fn ($a) => $a->where('username', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                        ->orWhereHas('booking', fn ($b) => $b->where('nama_aset', 'like', "%{$search}%"));
                }
            });
        }
    }

    private function applyAssignmentFilter($query, mixed $assignment, Admin $admin): void
    {
        if ($assignment === 'me') {
            $query->where('tickets.assigned_admin_id', $admin->id);
        } elseif ($assignment === 'unassigned') {
            $query->whereNull('tickets.assigned_admin_id');
        } elseif (is_scalar($assignment) && ctype_digit((string) $assignment) && (int) $assignment > 0) {
            $query->where('tickets.assigned_admin_id', (int) $assignment);
        }
    }

    private function formatTicketRowSignature(Ticket $t): string
    {
        return implode('|', [
            $t->id,
            $t->status ?? '',
            $t->assigned_admin_id ?? '',
            $t->priority ?? '',
            $t->assignment_queued_at?->toIso8601String() ?? '',
            $t->updated_at?->toIso8601String() ?? '',
            $t->diserahkan_at?->toIso8601String() ?? '',
            $t->pengembalian_diajukan_at?->toIso8601String() ?? '',
            $t->dikembalikan_at?->toIso8601String() ?? '',
            $t->booking?->status ?? '',
            $t->booking?->updated_at?->toIso8601String() ?? '',
            $t->csat?->rating ?? '',
        ]);
    }

    private function resolveVisibleOperators(Admin $admin)
    {
        $isSuperAdmin = $admin->hasRole(['superadmin', 'Super Admin', 'super_admin', 'Superadmin'])
            || str_contains(strtolower($admin->username ?? ''), 'superadmin');

        if ($isSuperAdmin) {
            $operators = Admin::query()->get(['id', 'name', 'username']);
        } else {
            $adminUnitIds = $admin->units()->pluck('units.id')->filter()->all();
            $adminSubUnits = $admin->subUnits()->get(['sub_units.id', 'sub_units.unit_id']);
            $subUnitIds = $adminSubUnits->pluck('id')->filter()->all();
            $unitIds = array_values(array_unique(array_merge(
                $adminUnitIds,
                $adminSubUnits->pluck('unit_id')->filter()->all(),
            )));

            $assignedIds = Ticket::query()
                ->where(function ($q) use ($admin) {
                    $q->accessibleBy($admin)->orWhere(fn ($sub) => $sub->submittedBy($admin));
                })
                ->whereNotNull('assigned_admin_id')
                ->distinct()
                ->pluck('assigned_admin_id')
                ->filter()
                ->all();

            $operators = Admin::query()
                ->where(function ($q) use ($admin, $unitIds, $subUnitIds, $assignedIds) {
                    $q->where('id', $admin->id);
                    if (! empty($unitIds)) {
                        $q->orWhereHas('units', fn ($u) => $u->whereIn('units.id', $unitIds));
                    }
                    if (! empty($subUnitIds)) {
                        $q->orWhereHas('subUnits', fn ($su) => $su->whereIn('sub_units.id', $subUnitIds));
                    }
                    if (! empty($assignedIds)) {
                        $q->orWhereIn('id', $assignedIds);
                    }
                })
                ->get(['id', 'name', 'username']);
        }

        return $operators
            ->sortBy(fn (Admin $op) => strtolower($op->name ?: $op->username))
            ->values();
    }

    public function create()
    {
        return Inertia::render('Admin/Tiketing/Create', [
            'unitList' => Unit::aktif()->orderBy('nama_unit')->get(),
        ]);
    }

    public function store(Request $request, AdminTicketCreator $creator)
    {
        if (is_string($request->form_data)) {
            $request->merge(['form_data' => json_decode($request->form_data, true) ?? []]);
        }

        $request->validate([
            'unit_id' => 'required|exists:units,id',
            'sub_unit_id' => 'required|exists:sub_units,id',
            'form_data' => 'required|array',
            'attachments' => 'nullable|array',
            'attachments.*' => 'nullable|array|max:3',
            'attachments.*.*' => UploadValidation::attachmentRules(3072),
            'general_attachments' => 'nullable|array|max:3',
            'general_attachments.*' => UploadValidation::attachmentRules(3072),
        ], array_merge(
            UploadValidation::messages('attachments.*.*', 3, 3),
            UploadValidation::messages('general_attachments.*', 3, 3)
        ));

        $formData = (array) $request->form_data;
        $formFields = FormField::where('sub_unit_id', $request->sub_unit_id)->get();
        foreach ($formFields as $field) {
            if (! $field->wajib || $field->isUpload() || $field->tipe_field === 'info_peraturan') {
                continue;
            }
            if (! FormFieldDateValidator::isFieldVisible($field, $formData)) {
                continue;
            }
            $fieldKey = (string) $field->id;
            if (empty($formData[$fieldKey])) {
                return back()->withErrors([
                    'form_data.'.$fieldKey => "Field \"{$field->label}\" wajib diisi.",
                ]);
            }
        }

        $formData = FormFieldDateValidator::validateAndNormalize($formFields, $formData);

        $subUnit = SubUnit::findOrFail($request->sub_unit_id);
        $subUnit->load('formFields');
        $window = TicketSlaSchedule::window(TicketSlaSchedule::inputs($subUnit, $formFields, $formData));
        $formDeadline = TicketSlaSchedule::extensionDeadline(TicketSlaSchedule::extensionInput($subUnit, $formFields, $formData));

        $admin = auth('admin')->user();

        $ticket = $creator->create($admin, [[
            'data' => [
                'unit_id' => (int) $request->unit_id,
                'sub_unit_id' => (int) $request->sub_unit_id,
                'form_data' => $formData,
                'attachments' => (array) $request->file('attachments'),
                'general_attachments' => (array) $request->file('general_attachments'),
            ],
            'subUnit' => $subUnit,
            'window' => $window,
            'formDeadline' => $formDeadline,
        ]])[0];

        $creator->notifyAdmins($ticket, $admin->id);

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.created');

        return redirect()->route('admin.tiket.index')->with('success', 'Tiket berhasil diajukan!');
    }

    public function activeAssigned(Request $request): JsonResponse
    {
        return response()->json([
            'data' => TicketWorkQueue::payload((int) $request->user('admin')->id),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Ticket $ticket)
    {
        $admin = auth('admin')->user();
        $canManage = $ticket->isAccessibleBy($admin);
        if (! $canManage && ! $admin->hasRole(['Admin', 'admin'])) {
            abort(403);
        }

        $ticket = TicketWorkQueue::syncTicketIfWorkHoursOpen($ticket);

        $ticket->load([
            'user', 'user.divisi', 'user.orgUnit', 'user.jabatan', 'createdByAdmin', 'assignedAdmin:id,name,username',
            'diserahkanOlehAdmin:id,name,username', 'penerimaAlatUser:id,name,username', 'diterimaKembaliOlehAdmin:id,name,username',
            'unit', 'subUnit.formFields', 'orgDivisi', 'orgUnit', 'jabatan',
            'attachments.field', 'attachments.log', 'attachments.log.admin', 'slaTracking',
            'booking', 'csat',
            'logs' => fn ($q) => $q->latest('timestamp'),
            'logs.admin',
            'logs.attachments',
            'editHistories.editor',
        ]);

        $formFields = FormField::where('sub_unit_id', $ticket->sub_unit_id)
            ->orderBy('urutan')
            ->get();

        $operators = Admin::whereHas('units', function ($query) use ($ticket) {
            $query->where('units.id', $ticket->unit_id);
        })->get(['id', 'name', 'username']);

        $isEquipmentLoan = EquipmentLoanService::isLoanTicket($ticket);
        $bookingSummary = BookingService::extractBookingSummary($ticket, $admin);

        return Inertia::render('Admin/Tiketing/Detail', [
            'ticket' => $ticket,
            'formFields' => $formFields,
            'operators' => $operators,
            'isSubmittedByMe' => $ticket->isSubmittedBy($admin),
            'isAssignedToMe' => $ticket->assigned_admin_id !== null && (int) $ticket->assigned_admin_id === (int) $admin->id,
            'canManage' => $canManage,
            'canCancelTicket' => $ticket->canBeCancelledByAdmin($admin),
            'canEditForm' => $canManage && in_array(strtolower((string) $ticket->status), TicketFormEditor::EDITABLE_STATUSES, true),
            'canActivateFromQueue' => $canManage && $this->canManageQueueAction($admin, $ticket),
            'work_hours' => TicketWorkQueue::workHoursFor($ticket, $admin),
            'isEquipmentLoan' => $isEquipmentLoan,
            'canManageEquipmentLoan' => $isEquipmentLoan && EquipmentLoanService::canManageLoanTicket($ticket, $admin),
            'canReportEquipmentReturn' => $isEquipmentLoan && EquipmentLoanService::canReportReturn($ticket, $admin),
            'loanSummary' => $isEquipmentLoan ? EquipmentLoanService::extractLoanSummary($ticket) : null,
            'loanAttachments' => $isEquipmentLoan
                ? EquipmentLoanService::extractLoanAttachments($ticket)
                : ['serah' => [], 'pengajuan_kembali' => [], 'kembali' => []],
            'bookingSummary' => $bookingSummary,
            'canFinishBookingEarly' => (bool) ($bookingSummary['can_finish_early'] ?? false),
        ]);
    }

    public function pollLogs(Ticket $ticket): JsonResponse
    {
        $admin = auth('admin')->user();
        $canManage = $admin ? $ticket->isAccessibleBy($admin) : false;

        if (! $admin || (! $canManage && ! $admin->hasRole(['Admin', 'admin']))) {
            abort(403, 'Kamu tidak berhak mengakses tiket ini.');
        }

        return response()->json(TicketChatBridgeService::buildTicketPollPayload($ticket, $canManage));
    }

    public function updateStatus(Request $request, Ticket $ticket, SlaCalculator $slaCalculator)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak mengubah status tiket ini.');
        }

        $request->validate([
            'status' => 'required|string',
            'catatan' => 'nullable|string|max:1000',
            'from_assign_prompt' => 'nullable|boolean',
            // Status changes no longer carry files: extra attachments go to chat.
            'general_attachments' => 'prohibited',
        ], [
            'general_attachments.prohibited' => 'Kirim lampiran tambahan melalui chat tiket.',
        ]);

        try {
            TicketStatusService::applyTransition(
                $ticket,
                $request->status,
                $request->catatan,
                $admin,
                [],
                null,
                false,
                $request->boolean('from_assign_prompt'),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $queued = $ticket->assignment_queued_at !== null;

        return redirect()->back()->with(
            'success',
            $queued
                ? 'Tiket dimasukkan ke antrean petugas dan akan otomatis diproses saat giliran tiba.'
                : 'Status tiket berhasil diubah.'
        );
    }

    public function storeCsat(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $admin || ! $ticket->isSubmittedBy($admin)) {
            abort(403, 'Hanya pengaju tiket yang dapat memberikan rating.');
        }

        if (! in_array(strtolower((string) $ticket->status), ['solve', 'selesai'], true)) {
            return back()->withErrors([
                'rating' => 'Rating hanya bisa diberikan untuk tiket yang sudah diselesaikan.',
            ]);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'komentar' => 'nullable|string|max:1000',
        ]);

        Csat::updateOrCreate(
            ['ticket_id' => $ticket->id],
            [
                'user_id' => $ticket->user_id,
                'admin_id' => $admin->id,
                'rating' => (int) $validated['rating'],
                'komentar' => $validated['komentar'] ?? null,
            ]
        );

        if ($ticket->status !== 'Selesai' && Ticket::whereKey($ticket->id)
            ->whereRaw('LOWER(status) IN (?, ?)', ['solve', 'selesai'])
            ->update(['status' => 'Selesai'])) {
            $ticket->status = 'Selesai';
        }

        try {
            $ticket->loadMissing('subUnit');
            $unitId = $ticket->subUnit?->unit_id ?? $ticket->unit_id;
            $assignedAdminId = $ticket->assigned_admin_id;

            $notifiedAdmins = Admin::query()
                ->where('id', '!=', $admin->id)
                ->where(function ($q) use ($unitId, $assignedAdminId) {
                    if ($unitId !== null) {
                        $q->whereHas('units', fn ($u) => $u->where('units.id', $unitId));
                    }
                    if ($assignedAdminId !== null) {
                        $q->orWhere('id', $assignedAdminId);
                    }
                    $q->orWhereHas('roles', fn ($r) => $r->whereIn('name', ['superadmin', 'Super Admin', 'super_admin', 'Superadmin']));
                })
                ->get();

            if ($notifiedAdmins->isNotEmpty()) {
                \Illuminate\Support\Facades\Notification::send(
                    $notifiedAdmins,
                    new TicketRatedAdminNotification($ticket, (int) $validated['rating'], $validated['komentar'] ?? '')
                );
            }
        } catch (\Throwable $e) {
            \Log::warning('Gagal mengirim notifikasi rating tiket admin: '.$e->getMessage());
        }

        return back()->with('success', 'Terima kasih atas rating kamu!');
    }

    private function canManageQueueAction(Admin $admin, Ticket $ticket): bool
    {
        return $admin->hasRole(['superadmin', 'Super Admin', 'super_admin', 'Superadmin'])
            || $admin->isCoordinator()
            || $admin->checkPermissionTo('akses-assign-operator')
            || ($ticket->assigned_admin_id !== null && (int) $ticket->assigned_admin_id === (int) $admin->id);
    }

    public function enqueuePending(Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak mengelola tiket ini.');
        }

        if (! $this->canManageQueueAction($admin, $ticket)) {
            abort(403, 'Kamu tidak memiliki hak akses untuk memasukkan tiket ini ke antrean.');
        }

        try {
            $updated = TicketWorkQueue::enqueuePending($ticket, $admin);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $queued = $updated->assignment_queued_at !== null;

        return redirect()->back()->with(
            'success',
            $queued
                ? 'Tiket berhasil dimasukkan ke antrean petugas.'
                : 'Slot petugas kosong; tiket langsung diaktifkan untuk dikerjakan.'
        );
    }

    public function activateFromQueue(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak mengelola tiket ini.');
        }

        if (! $this->canManageQueueAction($admin, $ticket)) {
            abort(403, 'Kamu tidak memiliki hak akses untuk menukar tiket antrean ini.');
        }

        try {
            TicketWorkQueue::swapWithActive($ticket, $admin);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Tiket antrean berhasil dijadikan tiket aktif.');
    }

    public function resumeWork(Ticket $ticket, SlaCalculator $slaCalculator)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak melanjutkan tiket ini.');
        }
        if ($ticket->assigned_admin_id === null || (int) $ticket->assigned_admin_id !== (int) $admin->id) {
            abort(403, 'Hanya petugas yang ditugaskan yang dapat melanjutkan tiket ini.');
        }

        try {
            TicketWorkQueue::resumeAfterHours($ticket, $admin, $slaCalculator);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Tiket dilanjutkan.');
    }

    public function updateForm(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak mengedit formulir tiket ini.');
        }

        $validated = $request->validate([
            'form_data' => 'required|array',
            'priority' => 'nullable|string',
            'edit_reason' => 'required|string|min:5|max:500',
        ]);

        $history = TicketFormEditor::apply(
            $ticket,
            $validated['form_data'],
            $validated['priority'] ?? null,
            $validated['edit_reason'],
            $admin
        );

        if (! $history) {
            return redirect()->back()->with('error', 'Tidak ada data yang berubah.');
        }

        return redirect()->back()->with('success', 'Formulir tiket berhasil diperbarui.');
    }

    public function updatePriority(Request $request, Ticket $ticket, SlaCalculator $slaCalculator)
    {
        if (! $ticket->isAccessibleBy(auth('admin')->user())) {
            abort(403, 'Kamu tidak berhak mengubah prioritas tiket ini.');
        }

        $request->validate([
            'priority' => 'required|string|in:Rendah,Sedang,Tinggi,Urgen',
        ]);

        DB::transaction(function () use ($ticket, $request, $slaCalculator) {
            $ticket = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $oldPriority = $ticket->priority;
            $newPriority = $request->priority;
            if ($oldPriority === $newPriority) {
                return;
            }

            $ticket->update(['priority' => $newPriority]);

            $sla = $ticket->slaTracking()->lockForUpdate()->first();
            if ($sla) {
                $sla->setRelation('ticket', $ticket);
                $slaCalculator->updatePriorityDeadlines($sla);
            }

            TicketLog::create([
                'ticket_id' => $ticket->id,
                'admin_id' => auth('admin')->id(),
                'aksi' => 'update_priority',
                'catatan' => 'Prioritas diubah dari '.($oldPriority ?? 'Belum diset')." menjadi $newPriority",
            ]);

            // Antrean diurutkan per prioritas, jadi posisi petugas bisa berubah.
            if ($ticket->status === 'pending' && $ticket->assigned_admin_id !== null) {
                $adminId = (int) $ticket->assigned_admin_id;
                DB::afterCommit(function () use ($adminId) {
                    try {
                        broadcast(new ActiveAssignedTicketChanged($adminId));
                    } catch (\Throwable $e) {
                        \Log::warning("Gagal mengirim pembaruan antrean untuk petugas #{$adminId}: ".$e->getMessage());
                    }
                });
            }
        });

        return redirect()->back()->with('success', 'Prioritas tiket berhasil diatur.');
    }

    public function downloadAttachment(TicketAttachment $attachment)
    {
        $admin = auth('admin')->user();
        $ticket = $attachment->ticket;
        if (! $ticket || (! $admin->hasRole(['Admin', 'admin']) && ! $ticket->isAccessibleBy($admin))) {
            abort(403, 'Kamu tidak berhak mengakses lampiran ini.');
        }

        return DocumentContentService::downloadAttachment(
            (string) $attachment->file_path,
            (string) ($attachment->original_name ?: basename((string) $attachment->file_path)),
        );
    }

    public function viewAttachment(TicketAttachment $attachment)
    {
        $admin = auth('admin')->user();
        $ticket = $attachment->ticket;
        if (! $ticket || (! $admin->hasRole(['Admin', 'admin']) && ! $ticket->isAccessibleBy($admin))) {
            abort(403, 'Kamu tidak berhak mengakses lampiran ini.');
        }

        return DocumentContentService::streamInlineOrDownload(
            (string) $attachment->file_path,
            (string) ($attachment->original_name ?: basename((string) $attachment->file_path)),
            $attachment->mime_type,
        );
    }

    public function previewAttachment(TicketAttachment $attachment): JsonResponse
    {
        $admin = auth('admin')->user();
        $ticket = $attachment->ticket;
        if (! $ticket || (! $admin->hasRole(['Admin', 'admin']) && ! $ticket->isAccessibleBy($admin))) {
            abort(403, 'Kamu tidak berhak mengakses lampiran ini.');
        }

        return DocumentContentService::previewSpreadsheetResponse(
            (string) $attachment->file_path,
            (string) ($attachment->original_name ?: basename((string) $attachment->file_path)),
            $attachment->mime_type,
        );
    }

    public function assignOperator(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak menugaskan tiket ini.');
        }

        if (! $admin->hasRole(['superadmin', 'Super Admin']) && ! $admin->isCoordinator()) {
            abort(403, 'Kamu tidak memiliki hak akses untuk menugaskan operator.');
        }

        $validated = $request->validate([
            'assigned_admin_id' => 'required|exists:admins,id',
            'auto_process_decision' => 'nullable|in:yes,no',
        ]);

        $operator = Admin::find($validated['assigned_admin_id']);
        if (! $operator) {
            return redirect()->back()->with('error', 'Petugas tidak ditemukan.');
        }

        if (! $operator->units()->where('units.id', $ticket->unit_id)->exists()) {
            return redirect()->back()->with('error', 'Operator tidak terdaftar pada unit layanan ini.');
        }

        try {
            $assigned = TicketWorkQueue::assign(
                $ticket,
                $operator,
                $admin,
                $validated['auto_process_decision'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $queued = $assigned->assignment_queued_at !== null && (int) $ticket->assigned_admin_id !== (int) $operator->id;

        return redirect()->back()->with('success', $queued ? 'Tiket masuk antrean petugas.' : 'Operator berhasil ditugaskan.');
    }

    public function moveInQueue(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();

        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak mengubah antrean tiket ini.');
        }

        $validated = $request->validate([
            'direction' => 'required|in:up,down',
        ]);

        try {
            TicketWorkQueue::moveInQueue($ticket, $validated['direction'] === 'up' ? -1 : 1);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Urutan antrean diperbarui.');
    }

    public function cancel(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        $isSuperAdmin = $admin->hasRole(['superadmin', 'Super Admin', 'super_admin', 'Superadmin'])
            || str_contains(strtolower($admin->username ?? ''), 'superadmin');
        $isCreator = $ticket->isSubmittedBy($admin);

        if (! $isSuperAdmin && ! $isCreator) {
            abort(403, 'Hanya pengaju tiket yang dapat membatalkan tiket ini.');
        }

        $targetStatus = $isCreator ? 'dibatalkan' : 'reject';
        $catatan = $isCreator
            ? 'Tiket dibatalkan oleh pengaju ('.($admin->name ?? $admin->username).')'
            : 'Tiket ditolak/dibatalkan oleh Admin '.($admin->name ?? $admin->username);

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) use ($admin, $isCreator, $targetStatus, $catatan) {
                $locked->loadMissing('booking');

                if (in_array(strtolower((string) $locked->status), ['selesai', 'solve', 'dibatalkan', 'reject'], true)) {
                    throw new \InvalidArgumentException('Tiket yang sudah selesai, ditolak, atau dibatalkan tidak dapat dibatalkan.');
                }

                if ($locked->booking?->tanggal_selesai && $at->gte($locked->booking->tanggal_selesai)) {
                    throw new \InvalidArgumentException('Masa peminjaman telah berakhir, tidak dapat dibatalkan.');
                }

                if (! $isCreator && ! $locked->isOpenForCancellation()) {
                    throw new \InvalidArgumentException('Tiket hanya dapat dibatalkan saat berstatus open.');
                }

                $locked->update(['status' => $targetStatus]);
                $locked->booking?->update(['status' => $targetStatus]);

                TicketLog::create([
                    'ticket_id' => $locked->id,
                    'admin_id' => $admin->id,
                    'aksi' => $targetStatus,
                    'catatan' => $catatan,
                    'timestamp' => $at,
                ]);
            });
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        if ($isCreator) {
            try {
                $ticket->load('subUnit.unit.admins', 'assignedAdmin');
                $actorName = $admin->name ?? $admin->username ?? 'Admin';
                $recipients = collect();

                if ($ticket->assignedAdmin) {
                    $recipients->push($ticket->assignedAdmin);
                }

                if ($ticket->subUnit?->unit?->admins) {
                    $recipients = $recipients->merge($ticket->subUnit->unit->admins);
                }

                $recipients
                    ->unique('id')
                    ->reject(fn (Admin $recipient) => (int) $recipient->id === (int) $admin->id)
                    ->each(function (Admin $recipient) use ($actorName, $ticket): void {
                        $recipient->notify(new BrowserNotification(
                            'Tiket Dibatalkan',
                            "{$actorName} membatalkan tiket #{$ticket->formatted_id}",
                            "/admin/tiket/{$ticket->id}"
                        ));
                    });
            } catch (\Throwable $e) {
                \Log::error('Gagal kirim notif batal creator admin: '.$e->getMessage());
            }
        } else {
            try {
                $ticket->load('user');
                if ($ticket->user) {
                    $ticket->user->notify(new TicketStatusUpdatedNotification($ticket, $catatan));
                }
            } catch (\Exception $e) {
                \Log::error('Gagal kirim notif reject/cancel admin: '.$e->getMessage());
            }
        }

        app(SparcIntegrationService::class)->notifyIfEligible(
            $ticket,
            $isCreator ? 'ticket.cancelled' : 'ticket.status_updated'
        );

        return redirect()->back()->with(
            'success',
            $isCreator ? 'Tiket berhasil dibatalkan.' : 'Tiket berhasil ditolak.'
        );
    }

    public function cancelBooking(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak membatalkan booking tiket ini.');
        }

        $rawService = $ticket->subUnit?->nama_layanan ?? $ticket->booking?->tipe ?? 'Aset';
        $layananTitle = preg_match('/^peminjaman\s+/i', $rawService)
            ? $rawService
            : (preg_match('/^penggunaan\s+/i', $rawService)
                ? preg_replace('/^penggunaan\s+/i', 'Peminjaman ', $rawService)
                : "Peminjaman {$rawService}");

        $isCreator = $ticket->isSubmittedBy($admin);
        $targetStatus = $isCreator ? 'dibatalkan' : 'reject';

        $alasan = $request->input('catatan') ?: (
            $isCreator
                ? "{$layananTitle} dibatalkan oleh pengaju dan aset telah dibebaskan."
                : "{$layananTitle} ditolak oleh Admin dan aset telah dibebaskan."
        );

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) use ($admin, $targetStatus, $alasan) {
                $booking = $locked->booking;
                if (! $booking) {
                    throw new \InvalidArgumentException('Tidak ada data booking untuk tiket ini.');
                }
                if ($booking->tanggal_selesai && $at->gt($booking->tanggal_selesai)) {
                    throw new \InvalidArgumentException('Masa peminjaman telah berakhir, tidak dapat dibatalkan.');
                }

                $booking->update(['status' => $targetStatus]);
                $locked->update(['status' => $targetStatus]);

                TicketLog::create([
                    'ticket_id' => $locked->id,
                    'admin_id' => $admin->id,
                    'aksi' => $targetStatus,
                    'catatan' => $alasan,
                    'timestamp' => $at,
                ]);
            });
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        try {
            $ticket->load('user');
            if ($ticket->user) {
                $ticket->user->notify(new TicketStatusUpdatedNotification($ticket, $alasan));
                $ticket->user->notify(new BrowserNotification(
                    $isCreator ? 'Peminjaman Dibatalkan' : 'Peminjaman Ditolak',
                    "{$layananTitle} tiket #{$ticket->formatted_id} telah ".($isCreator ? 'dibatalkan' : 'ditolak')." oleh Admin. Kini tersedia kembali di Live Monitor.",
                    "/tiket/{$ticket->id}"
                ));
            }
        } catch (\Exception $e) {
            \Log::error('Gagal kirim notif cancel booking admin: '.$e->getMessage());
        }

        app(SparcIntegrationService::class)->notifyIfEligible(
            $ticket,
            $isCreator ? 'ticket.cancelled' : 'ticket.status_updated'
        );

        return redirect()->back()->with(
            'success',
            $isCreator
                ? 'Booking berhasil dibatalkan. Aset seketika tersedia kembali di Live Monitor.'
                : 'Booking ditolak. Aset seketika tersedia kembali di Live Monitor.'
        );
    }

    public function loanRecipientOptions(Request $request): JsonResponse
    {
        $admin = auth('admin')->user();
        $ticketId = $request->filled('ticket_id') ? (int) $request->query('ticket_id') : null;
        $search = $request->query('search');

        return response()->json([
            'data' => EquipmentLoanService::searchRecipientOptions(
                $admin,
                is_string($search) ? $search : null,
                $ticketId
            ),
        ]);
    }

    public function serahkanAlat(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! EquipmentLoanService::canManageLoanTicket($ticket, $admin)) {
            abort(403, 'Kamu tidak berhak mengelola serah-terima alat pada tiket ini.');
        }

        $validated = $request->validate([
            'penerima_alat_user_id' => 'nullable|integer|exists:users,id',
            'kondisi_serah' => 'nullable|string|in:baik,rusak,tidak_lengkap',
            'catatan_serah' => 'nullable|string|max:1000',
            'lampiran' => 'nullable|array|max:3',
            'lampiran.*' => UploadValidation::attachmentRules(3072),
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => UploadValidation::attachmentRules(3072),
        ], array_merge(
            UploadValidation::messages('lampiran.*', 3, 3),
            UploadValidation::messages('attachments.*', 3, 3)
        ));

        $files = $request->file('lampiran');
        if (empty($files)) {
            $files = $request->file('attachments', []);
        }
        $files = is_array($files) ? $files : ($files ? [$files] : []);

        try {
            EquipmentLoanService::markAsHandedOver(
                $ticket,
                $admin,
                isset($validated['penerima_alat_user_id']) ? (int) $validated['penerima_alat_user_id'] : null,
                $validated['kondisi_serah'] ?? 'baik',
                $validated['catatan_serah'] ?? null,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Alat berhasil ditandai sudah diserahkan.');
    }

    public function laporKembaliAlat(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! EquipmentLoanService::isBorrowedByAdmin($ticket, $admin) || EquipmentLoanService::canManageLoanTicket($ticket, $admin)) {
            abort(403, 'Kamu tidak memiliki hak akses untuk melaporkan pengembalian alat pada tiket ini.');
        }

        $validated = $request->validate([
            'catatan_pengajuan_kembali' => 'nullable|string|max:1000',
            'lampiran' => 'nullable|array|max:3',
            'lampiran.*' => UploadValidation::attachmentRules(3072),
        ], UploadValidation::messages('lampiran.*', 3, 3));

        $files = $request->file('lampiran', []);
        $files = is_array($files) ? $files : ($files ? [$files] : []);

        try {
            EquipmentLoanService::reportReturnByRequester(
                $ticket,
                $admin,
                $validated['catatan_pengajuan_kembali'] ?? null,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Laporan pengembalian alat berhasil dikirim. Menunggu konfirmasi operator.');
    }

    public function finishBookingEarly(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $admin || ! BookingService::canActorFinish($ticket, $admin)) {
            abort(403, 'Kamu tidak memiliki hak akses untuk menyelesaikan booking ruangan pada tiket ini.');
        }

        $validated = $request->validate([
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            BookingService::finishEarly($ticket, $admin, $validated['catatan'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Pemakaian ruangan berhasil diselesaikan. Ruangan sekarang berstatus Tersedia di Live Monitor.');
    }

    public function confirmBooking(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $admin || ! BookingService::isTicketRequester($ticket, $admin)) {
            abort(403, 'Hanya pembuat pengajuan yang dapat mengirim konfirmasi pemakaian atau pembatalan.');
        }

        $validated = $request->validate([
            'confirmation_type' => 'required|string|in:'.BookingService::USER_CONFIRM_USE.','.BookingService::USER_CONFIRM_CANCEL,
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            BookingService::recordUserConfirmation(
                $ticket,
                $admin,
                $validated['confirmation_type'],
                $validated['catatan'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->with('error', $e->getMessage());
        }

        $msg = $validated['confirmation_type'] === BookingService::USER_CONFIRM_CANCEL
            ? 'Informasi pembatalan berhasil dikirim ke petugas / Admin GA dan Superadmin.'
            : 'Konfirmasi pemakaian berhasil dikirim ke petugas / Admin GA dan Superadmin.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg])
            : redirect()->back()->with('success', $msg);
    }

    public function kembalikanAlat(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! EquipmentLoanService::canManageLoanTicket($ticket, $admin)) {
            abort(403, 'Kamu tidak berhak mengelola pengembalian alat pada tiket ini.');
        }

        $validated = $request->validate([
            'kondisi_kembali' => 'nullable|string|in:baik,rusak,tidak_lengkap',
            'catatan_kembali' => 'nullable|string|max:1000',
            'lampiran' => 'nullable|array|max:3',
            'lampiran.*' => UploadValidation::attachmentRules(3072),
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => UploadValidation::attachmentRules(3072),
        ], array_merge(
            UploadValidation::messages('lampiran.*', 3, 3),
            UploadValidation::messages('attachments.*', 3, 3)
        ));

        $files = $request->file('lampiran');
        if (empty($files)) {
            $files = $request->file('attachments', []);
        }
        $files = is_array($files) ? $files : ($files ? [$files] : []);

        try {
            EquipmentLoanService::markAsReturned(
                $ticket,
                $admin,
                $validated['kondisi_kembali'] ?? 'baik',
                $validated['catatan_kembali'] ?? null,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Alat berhasil ditandai sudah dikembalikan.');
    }

    public function reply(Request $request, Ticket $ticket)
    {
        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak membalas tiket ini.');
        }

        if (in_array($ticket->status, ['solve', 'selesai', 'reject', 'dibatalkan'])) {
            return redirect()->back()->with('error', 'Tidak dapat membalas tiket yang sudah selesai atau dibatalkan.');
        }

        $request->validate([
            'catatan' => 'required_without:general_attachments|nullable|string|max:1000',
            'general_attachments' => 'nullable|array|max:3',
            'general_attachments.*' => UploadValidation::attachmentRules(3072),
        ], UploadValidation::messages('general_attachments.*', 3, 3));

        $storedPaths = [];

        try {
            $log = DB::transaction(function () use ($ticket, $admin, $request, &$storedPaths) {
                $log = TicketChatBridgeService::createReplyLog(
                    $ticket,
                    $admin,
                    filled($request->catatan) ? $request->catatan : '[Lampiran Tiket]'
                );

                $generalFiles = $request->file('general_attachments');
                if (! empty($generalFiles) && is_array($generalFiles)) {
                    foreach ($generalFiles as $file) {
                        if (! $file || ! is_a($file, UploadedFile::class) || ! $file->isValid()) {
                            continue;
                        }

                        $path = Storage::disk('attachments')->putFileAs(
                            "ticket-attachments/{$ticket->id}",
                            $file->getPathname(),
                            $file->hashName()
                        );
                        $storedPaths[] = $path;

                        TicketAttachment::create([
                            'ticket_id' => $ticket->id,
                            'field_id' => null,
                            'ticket_log_id' => $log->id,
                            'file_path' => $path,
                            'original_name' => $file->getClientOriginalName(),
                            'mime_type' => $file->getMimeType(),
                            'file_size' => $file->getSize(),
                            'wajib' => false,
                        ]);
                    }
                }

                $log->load('attachments');
                TicketChatBridgeService::syncTicketReplyToChat($ticket, $log);

                return $log;
            });
        } catch (\Throwable $e) {
            Storage::disk('attachments')->delete($storedPaths);

            throw $e;
        }

        TicketChatBridgeService::afterCommit(fn () => $log->broadcastTimeline());

        TicketChatBridgeService::notifyReplyRecipients($ticket->loadMissing('user'), $admin, $log->catatan);

        try {
            if ($ticket->user) {
                $ticket->user->notify(new BrowserNotification(
                    "Balasan Baru Tiket #{$ticket->formatted_id}",
                    'Admin '.($admin->name ?? $admin->username).' membalas tiket Anda: '.Str::limit($log->catatan, 80),
                    "/tiket/{$ticket->id}"
                ));
            }
        } catch (\Throwable $e) {
            \Log::error('Gagal kirim notif balasan admin: '.$e->getMessage());
        }

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.replied');

        return redirect()->back()->with('success', 'Balasan berhasil dikirim.');
    }

    public function updateReply(Request $request, Ticket $ticket, TicketLog $log, TicketChatBridgeService $bridge)
    {
        if ((int) $log->ticket_id !== (int) $ticket->id) {
            abort(404);
        }

        $admin = auth('admin')->user();
        if (! $ticket->isAccessibleBy($admin)) {
            abort(403, 'Kamu tidak berhak mengedit komentar pada tiket ini.');
        }

        if (strtolower((string) $log->aksi) !== 'balasan') {
            $msg = 'Log sistem tidak dapat diedit.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->back()->with('error', $msg);
        }

        if ($log->admin_id === null || (int) $log->admin_id !== (int) $admin->id) {
            abort(403, 'Kamu hanya dapat mengedit komentarmu sendiri.');
        }

        if (TicketChatBridgeService::isTicketClosed($ticket)) {
            $msg = 'Tiket sudah ditutup, komentar tidak dapat diedit.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->back()->with('error', $msg);
        }

        $validator = Validator::make($request->all(), [
            'catatan' => ['required', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json([
                    'message' => $validator->errors()->first('catatan'),
                    'errors' => $validator->errors()->toArray(),
                ], 422)
                : redirect()->back()->withErrors($validator);
        }

        $validated = $validator->validated();

        if (trim($validated['catatan']) === '') {
            return $request->expectsJson()
                ? response()->json(['message' => 'Komentar tidak boleh kosong.', 'errors' => ['catatan' => ['Komentar tidak boleh kosong.']]], 422)
                : redirect()->back()->withErrors(['catatan' => 'Komentar tidak boleh kosong.']);
        }

        try {
            $updated = $bridge->editTicketLog($ticket, $log, $validated['catatan']);
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Komentar berhasil diperbarui.',
                'log' => $updated,
            ]);
        }

        return redirect()->back()->with('success', 'Komentar berhasil diperbarui.');
    }
}
