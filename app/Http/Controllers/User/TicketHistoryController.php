<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\FormField;
use App\Models\SystemConfig;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use App\Notifications\BrowserNotification;
use App\Notifications\RevisionRequestedNotification;
use App\Notifications\TicketCommentPushNotification;
use App\Services\BookingService;
use App\Services\DocumentContentService;
use App\Services\EquipmentLoanService;
use App\Services\SparcIntegrationService;
use App\Services\TicketChatBridgeService;
use App\Services\TicketWorkQueue;
use App\Support\UploadValidation;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class TicketHistoryController extends Controller
{
    public function index(Request $request)
    {
        $state = $this->buildHistoryListState($request, forPoll: false);

        return Inertia::render('User/Tiket/Riwayat', [
            'tickets' => $state['tickets'],
            'filters' => $request->only('status', 'date_from', 'date_to', 'search', 'tab', 'facility_type', 'facility_stage'),
            'statuses' => ['open', 'on_proses', 'pending', 'solve', 'reject', 'dibatalkan', 'waiting_approval', 'need_revision'],
            'currentTab' => $state['tab'],
            'facilityType' => $state['facilityType'],
            'facilityStage' => $state['facilityStage'],
            'tabCounts' => $state['tabCounts'],
            'pollSignature' => $state['pollSignature'],
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $state = $this->buildHistoryListState($request, forPoll: true);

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
    private function buildHistoryListState(Request $request, bool $forPoll): array
    {
        $user = auth()->user();
        $now = Carbon::now();
        $matchedAdminIds = Ticket::matchedAdminIdsForUser($user);

        $applyUserOwnedScope = function ($q) use ($user, $matchedAdminIds): void {
            $q->where('tickets.user_id', $user->id);
            if (! empty($matchedAdminIds)) {
                $q->orWhereIn('tickets.created_by_admin_id', $matchedAdminIds);
            }
        };

        $applyFacilityUserScope = function ($q) use ($user, $matchedAdminIds): void {
            $q->where('tickets.user_id', $user->id)
                ->orWhere('tickets.penerima_alat_user_id', $user->id);
            if (! empty($matchedAdminIds)) {
                $q->orWhereIn('tickets.created_by_admin_id', $matchedAdminIds);
            }
        };

        $requestedTab = $request->input('tab', 'semua');
        $tab = in_array($requestedTab, ['semua', 'peminjaman_fasilitas'], true)
            ? $requestedTab
            : 'semua';

        $requestedFacilityType = $request->input('facility_type', 'semua');
        $facilityType = in_array($requestedFacilityType, ['semua', 'alat', 'monitor'], true)
            ? $requestedFacilityType
            : 'semua';

        $requestedFacilityStage = $request->input('facility_stage', 'aktif');
        $facilityStage = in_array($requestedFacilityStage, ['aktif', 'riwayat', 'semua'], true)
            ? $requestedFacilityStage
            : 'aktif';

        $totalOwnedCount = Ticket::query()->where($applyUserOwnedScope)->count();

        $activeFacilityCount = Ticket::query()
            ->where($applyFacilityUserScope)
            ->whereNotIn('status', ['reject', 'dibatalkan'])
            ->where(function ($q) use ($now): void {
                $q->where(function ($loanQ): void {
                    EquipmentLoanService::scopeLoanTickets($loanQ)
                        ->whereIn(DB::raw('LOWER(tickets.status)'), Ticket::WORKLOAD_FINISHED_STATUSES)
                        ->whereNull('dikembalikan_at');
                })->orWhereHas('booking', function ($bookingQ) use ($now): void {
                    $bookingQ->whereNotIn('status', BookingService::INACTIVE_BOOKING_STATUSES)
                        ->where('tanggal_selesai', '>', $now);
                });
            })
            ->count();

        $tabCounts = [
            'semua' => $totalOwnedCount,
            'peminjaman_fasilitas' => $activeFacilityCount,
        ];

        $page = max(1, (int) LengthAwarePaginator::resolveCurrentPage());
        $perPage = 10;
        $tickets = null;
        $total = 0;
        $latestTicketId = null;
        $pageSignatureRows = [];

        if ($tab === 'peminjaman_fasilitas') {
            $query = Ticket::query()
                ->where($applyFacilityUserScope)
                ->with([
                    'unit',
                    'subUnit.formFields',
                    'booking',
                    'diserahkanOlehAdmin:id,name,username',
                    'penerimaAlatUser:id,name,username',
                    'diterimaKembaliOlehAdmin:id,name,username',
                    'logs' => fn ($q) => $q->whereIn('aksi', ['alat_diserahkan', 'pengajuan_kembali_alat', 'alat_dikembalikan', 'booking_selesai_awal'])->with('attachments'),
                ]);

            if ($facilityType === 'alat') {
                EquipmentLoanService::scopeLoanTickets($query);
            } elseif ($facilityType === 'monitor') {
                $query->whereHas('booking', fn ($bq) => $bq->whereRaw('LOWER(tipe) != ?', ['alat']));
            } else {
                $query->where(function ($q): void {
                    EquipmentLoanService::scopeLoanTickets($q)
                        ->orWhereHas('booking');
                });
            }

            if ($facilityStage === 'aktif') {
                $query->whereNotIn('status', ['reject', 'dibatalkan'])
                    ->where(function ($q) use ($now): void {
                        $q->where(function ($loanQ): void {
                            EquipmentLoanService::scopeLoanTickets($loanQ)->whereNull('dikembalikan_at');
                        })->orWhereHas('booking', function ($bookingQ) use ($now): void {
                            $bookingQ->whereNotIn('status', BookingService::INACTIVE_BOOKING_STATUSES)
                                ->where('tanggal_selesai', '>', $now);
                        });
                    });
            } elseif ($facilityStage === 'riwayat') {
                $query->where(function ($q) use ($now): void {
                    $q->whereIn('status', ['reject', 'dibatalkan'])
                        ->orWhere(function ($loanQ): void {
                            EquipmentLoanService::scopeLoanTickets($loanQ)->whereNotNull('dikembalikan_at');
                        })
                        ->orWhereHas('booking', function ($bookingQ) use ($now): void {
                            $bookingQ->where('status', 'selesai')
                                ->orWhere('tanggal_selesai', '<=', $now);
                        });
                });
            }

            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }
            if ($request->filled('search')) {
                $search = trim((string) $request->search);
                $query->where(function ($q) use ($search): void {
                    $q->where('tickets.id', 'like', "%{$search}%")
                        ->orWhereHas('subUnit', fn ($s) => $s->where('nama_layanan', 'like', "%{$search}%"))
                        ->orWhereHas('unit', fn ($u) => $u->where('nama_unit', 'like', "%{$search}%"))
                        ->orWhereHas('booking', fn ($b) => $b->where('nama_aset', 'like', "%{$search}%")->orWhere('tipe', 'like', "%{$search}%"));
                });
            }

            $items = $query->orderByDesc('created_at')->orderByDesc('id')->get()->map(function (Ticket $t) use ($user, $now): Ticket {
                $isLoan = EquipmentLoanService::isLoanTicket($t);
                $loanSummary = $isLoan ? EquipmentLoanService::extractLoanSummary($t, $now) : null;
                $bookingSummary = BookingService::extractBookingSummary($t, $user, $now);

                $t->setAttribute('is_equipment_loan', $isLoan);
                $t->setAttribute('loan_summary', $loanSummary);
                $t->setAttribute('can_lapor_kembali', $isLoan && EquipmentLoanService::canReportReturn($t, $user));
                $t->setAttribute('booking_summary', $bookingSummary);
                $t->setAttribute('can_finish_booking_early', (bool) ($bookingSummary['can_finish_early'] ?? false));
                $t->unsetRelation('logs');

                return $t;
            });

            if ($facilityStage === 'aktif') {
                $items = $items->sort(function (Ticket $a, Ticket $b): int {
                    $rank = function (Ticket $t): int {
                        if ($t->getAttribute('can_finish_booking_early')) {
                            return 0;
                        }
                        if ($t->getAttribute('can_lapor_kembali') && $t->diserahkan_at !== null) {
                            return 1;
                        }
                        $loanSummary = $t->getAttribute('loan_summary');
                        if (! empty($loanSummary['is_return_reported'])) {
                            return 2;
                        }

                        return 3;
                    };

                    $rA = $rank($a);
                    $rB = $rank($b);
                    if ($rA !== $rB) {
                        return $rA <=> $rB;
                    }

                    $timeCmp = ($b->created_at?->timestamp ?? 0) <=> ($a->created_at?->timestamp ?? 0);
                    if ($timeCmp !== 0) {
                        return $timeCmp;
                    }

                    return (int) $b->id <=> (int) $a->id;
                })->values();
            }

            $total = $items->count();
            $latestTicketId = $items->first()?->id ? (int) $items->first()->id : null;
            $pageItems = $items->slice(($page - 1) * $perPage, $perPage)->values();

            $pageSignatureRows = $pageItems->map(fn (Ticket $t): string => $this->formatHistoryRowSignature($t))->all();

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
            $query = Ticket::query()->where($applyUserOwnedScope);

            // Filter status
            if ($request->has('status') && $request->status) {
                if (is_array($request->status)) {
                    $query->whereIn('status', $request->status);
                } else {
                    $query->where('status', $request->status);
                }
            }

            // Filter rentang tanggal
            if ($request->has('date_from') && $request->date_from) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->has('date_to') && $request->date_to) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('tickets.id', 'like', "%{$search}%")
                        ->orWhereHas('subUnit', fn ($s) => $s->where('nama_layanan', 'like', "%{$search}%"))
                        ->orWhereHas('unit', fn ($u) => $u->where('nama_unit', 'like', "%{$search}%"));
                });
            }

            $orderedQuery = (clone $query)
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            if ($forPoll) {
                $total = (clone $query)->count();
                $latestTicketId = (clone $orderedQuery)->limit(1)->value('tickets.id');
                $latestTicketId = $latestTicketId !== null ? (int) $latestTicketId : null;

                $pageItems = $orderedQuery
                    ->with('booking:id,ticket_id,status,updated_at')
                    ->offset(($page - 1) * $perPage)
                    ->limit($perPage)
                    ->get([
                        'tickets.id',
                        'tickets.status',
                        'tickets.assigned_admin_id',
                        'tickets.assignment_queued_at',
                        'tickets.updated_at',
                        'tickets.diserahkan_at',
                        'tickets.pengembalian_diajukan_at',
                        'tickets.dikembalikan_at',
                    ]);

                $pageSignatureRows = $pageItems->map(fn (Ticket $t): string => $this->formatHistoryRowSignature($t))->all();
            } else {
                $tickets = $orderedQuery
                    ->with(['unit', 'subUnit', 'booking'])
                    ->paginate($perPage)
                    ->withQueryString();

                $total = $tickets->total();
                $latestTicketId = $page === 1
                    ? ($tickets->getCollection()->first()?->id ? (int) $tickets->getCollection()->first()->id : null)
                    : ((clone $orderedQuery)->limit(1)->value('tickets.id') !== null ? (int) (clone $orderedQuery)->limit(1)->value('tickets.id') : null);

                $pageSignatureRows = $tickets->getCollection()
                    ->map(fn (Ticket $t): string => $this->formatHistoryRowSignature($t))
                    ->all();
            }
        }

        $pollSignature = sha1((string) json_encode([
            'tab' => $tab,
            'facility_type' => $facilityType,
            'facility_stage' => $facilityStage,
            'page' => $page,
            'total' => $total,
            'tab_counts' => $tabCounts,
            'page_rows' => $pageSignatureRows,
        ]));

        return [
            'tab' => $tab,
            'facilityType' => $facilityType,
            'facilityStage' => $facilityStage,
            'tickets' => $tickets,
            'total' => $total,
            'latestTicketId' => $latestTicketId,
            'tabCounts' => $tabCounts,
            'pollSignature' => $pollSignature,
        ];
    }

    private function formatHistoryRowSignature(Ticket $t): string
    {
        return implode('|', [
            $t->id,
            $t->status ?? '',
            $t->assigned_admin_id ?? '',
            $t->assignment_queued_at?->toIso8601String() ?? '',
            $t->updated_at?->toIso8601String() ?? '',
            $t->diserahkan_at?->toIso8601String() ?? '',
            $t->pengembalian_diajukan_at?->toIso8601String() ?? '',
            $t->dikembalikan_at?->toIso8601String() ?? '',
            $t->booking?->status ?? '',
            $t->booking?->updated_at?->toIso8601String() ?? '',
        ]);
    }

    public function download(TicketAttachment $attachment)
    {
        $ticket = $attachment->ticket;
        if (! $ticket || ! $ticket->isOwnedByUser(auth()->user())) {
            abort(403);
        }

        return DocumentContentService::downloadAttachment(
            (string) $attachment->file_path,
            (string) ($attachment->original_name ?: basename((string) $attachment->file_path)),
        );
    }

    public function viewAttachment(TicketAttachment $attachment)
    {
        $ticket = $attachment->ticket;
        if (! $ticket || ! $ticket->isOwnedByUser(auth()->user())) {
            abort(403);
        }

        return DocumentContentService::streamInlineOrDownload(
            (string) $attachment->file_path,
            (string) ($attachment->original_name ?: basename((string) $attachment->file_path)),
            $attachment->mime_type,
        );
    }

    public function previewAttachment(TicketAttachment $attachment)
    {
        $ticket = $attachment->ticket;
        if (! $ticket || ! $ticket->isOwnedByUser(auth()->user())) {
            abort(403);
        }

        return DocumentContentService::previewSpreadsheetResponse(
            (string) $attachment->file_path,
            (string) ($attachment->original_name ?: basename((string) $attachment->file_path)),
            $attachment->mime_type,
        );
    }

    public function show(Ticket $ticket)
    {
        $authUser = auth()->user();
        $isAllowedRecipient = $ticket->penerima_alat_user_id !== null && (int) $ticket->penerima_alat_user_id === (int) $authUser->id;
        // Pastikan tiket milik user yang login
        if (! $ticket->isOwnedByUser($authUser) && ! $isAllowedRecipient) {
            abort(403, 'Kamu tidak memiliki akses ke tiket ini.');
        }

        $ticket = TicketWorkQueue::syncTicketIfWorkHoursOpen($ticket);

        $ticket->load([
            'unit',
            'subUnit.formFields',
            'orgDivisi',
            'orgUnit',
            'jabatan',
            'booking',
            'createdByAdmin:id,name,username',
            'diserahkanOlehAdmin:id,name,username',
            'penerimaAlatUser:id,name,username',
            'diterimaKembaliOlehAdmin:id,name,username',
            'attachments.field',
            'attachments.log',
            'attachments.log.admin',
            'csat',
            'logs' => function ($q) {
                $q->orderBy('timestamp', 'desc');
            },
            'logs.admin',
            'logs.attachments',
            'editHistories.editor',
        ]);

        // Ambil form fields untuk mapping label
        $formFields = FormField::where('sub_unit_id', $ticket->sub_unit_id)
            ->orderBy('urutan')
            ->get();

        $maxRevisions = (int) SystemConfig::getValue('max_revisions', 5);
        $isEquipmentLoan = EquipmentLoanService::isLoanTicket($ticket);
        $user = auth()->user();
        $bookingSummary = BookingService::extractBookingSummary($ticket, $user);

        return Inertia::render('User/Tiket/Detail', [
            'ticket' => $ticket,
            'formFields' => $formFields,
            'maxRevisions' => $maxRevisions,
            'work_hours' => TicketWorkQueue::workHoursFor($ticket, $user),
            'isEquipmentLoan' => $isEquipmentLoan,
            'canReportReturn' => $isEquipmentLoan && EquipmentLoanService::canReportReturn($ticket, $user),
            'loanSummary' => $isEquipmentLoan ? EquipmentLoanService::extractLoanSummary($ticket) : null,
            'loanAttachments' => $isEquipmentLoan
                ? EquipmentLoanService::extractLoanAttachments($ticket)
                : ['serah' => [], 'pengajuan_kembali' => [], 'kembali' => []],
            'bookingSummary' => $bookingSummary,
            'canFinishBookingEarly' => (bool) ($bookingSummary['can_finish_early'] ?? false),
        ]);
    }

    public function pollLogs(Ticket $ticket)
    {
        $user = auth()->user();
        if (! $user || ! $ticket->isOwnedByUser($user)) {
            abort(403, 'Kamu tidak memiliki akses ke tiket ini.');
        }

        return response()->json(TicketChatBridgeService::buildTicketPollPayload($ticket));
    }

    public function cancel(Ticket $ticket)
    {
        if ($ticket->user_id !== auth()->id()) {
            abort(403);
        }

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) {
                $booking = $locked->booking;
                if ($booking?->tanggal_selesai && $at->gte($booking->tanggal_selesai)) {
                    throw new \InvalidArgumentException('Masa peminjaman telah berakhir, tidak dapat dibatalkan.');
                }

                $canCancelBooking = $booking && $at->lt($booking->tanggal_mulai)
                    && ! in_array($booking->status, ['dibatalkan', 'reject', 'selesai'], true);
                if (! $locked->isOpenForCancellation() && ! $canCancelBooking) {
                    throw new \InvalidArgumentException('Hanya tiket berstatus Open atau peminjaman yang belum dimulai yang bisa dibatalkan.');
                }

                $locked->update(['status' => 'dibatalkan']);
                $booking?->update(['status' => 'dibatalkan']);

                TicketLog::create([
                    'ticket_id' => $locked->id,
                    'admin_id' => null,
                    'aksi' => 'dibatalkan',
                    'catatan' => 'Tiket/peminjaman dibatalkan oleh user '.auth()->user()->username,
                    'timestamp' => $at,
                ]);
            });
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        // Notifikasi ke Admin unit terkait
        try {
            $ticket->load('subUnit.unit.admins');
            $admins = $ticket->subUnit?->unit?->admins ?? collect();
            foreach ($admins as $admin) {
                $admin->notify(new BrowserNotification(
                    'Peminjaman Dibatalkan',
                    'User '.(auth()->user()->name ?? auth()->user()->username)." membatalkan tiket/booking #{$ticket->formatted_id}",
                    "/admin/tiket/{$ticket->id}"
                ));
            }
        } catch (\Exception $e) {
            \Log::error('Gagal kirim notif batal user: '.$e->getMessage());
        }

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.cancelled');

        return redirect()->route('tiket.riwayat')->with('success', 'Tiket dan jadwal peminjaman berhasil dibatalkan. Aset kini tersedia kembali.');
    }

    public function reply(Request $request, Ticket $ticket)
    {
        if ($ticket->user_id !== auth()->id()) {
            abort(403);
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
            $log = DB::transaction(function () use ($ticket, $request, &$storedPaths) {
                $log = TicketChatBridgeService::createReplyLog(
                    $ticket,
                    null,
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

        TicketChatBridgeService::notifyReplyRecipients($ticket->loadMissing(['user', 'subUnit.unit']), null, $log->catatan);

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.replied');

        return redirect()->back()->with('success', 'Balasan berhasil dikirim.');
    }

    public function updateReply(Request $request, Ticket $ticket, TicketLog $log, TicketChatBridgeService $bridge)
    {
        if ((int) $log->ticket_id !== (int) $ticket->id) {
            abort(404);
        }

        if ((int) $ticket->user_id !== (int) auth()->id()) {
            abort(403);
        }

        if (strtolower((string) $log->aksi) !== 'balasan') {
            $msg = 'Log sistem tidak dapat diedit.';

            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->back()->with('error', $msg);
        }

        if ($log->admin_id !== null) {
            abort(403, 'Kamu tidak berhak mengedit komentar admin.');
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

    public function acceptResult(Ticket $ticket)
    {
        if ($ticket->user_id !== auth()->id()) {
            abort(403);
        }

        if ($ticket->status !== 'solve') {
            return redirect()->back()->with('error', 'Tiket tidak dalam status selesai.');
        }

        if (! $ticket->subUnit->is_revision_enabled) {
            return redirect()->back()->with('error', 'Fitur revisi tidak diaktifkan untuk jenis layanan ini.');
        }

        $ticket->update(['is_result_accepted' => true]);

        TicketLog::create([
            'ticket_id' => $ticket->id,
            'admin_id' => null,
            'aksi' => 'accepted',
            'catatan' => 'Hasil akhir diterima oleh user.',
        ]);

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.result_accepted');

        return redirect()->back()->with('success', 'Hasil telah kamu terima.');
    }

    public function requestRevision(Request $request, Ticket $ticket)
    {
        if ($ticket->user_id !== auth()->id()) {
            abort(403);
        }

        if ($ticket->status !== 'solve') {
            return redirect()->back()->with('error', 'Tiket tidak dalam status selesai.');
        }

        if (! $ticket->subUnit->is_revision_enabled) {
            return redirect()->back()->with('error', 'Fitur revisi tidak diaktifkan untuk jenis layanan ini.');
        }

        $maxRevisions = (int) SystemConfig::getValue('max_revisions', 5);

        if ($ticket->revision_count >= $maxRevisions) {
            return redirect()->back()->with('error', 'Kamu telah mencapai batas maksimal revisi ('.$maxRevisions.' kali).');
        }

        $request->validate([
            'catatan' => 'required|string|max:1000',
            'general_attachments' => 'nullable|array|max:3',
            'general_attachments.*' => UploadValidation::attachmentRules(3072),
        ], UploadValidation::messages('general_attachments.*', 3, 3));

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) use ($request, $maxRevisions) {
                if ($locked->status !== 'solve') {
                    throw new \InvalidArgumentException('Tiket tidak dalam status selesai.');
                }
                if ($locked->revision_count >= $maxRevisions) {
                    throw new \InvalidArgumentException('Kamu telah mencapai batas maksimal revisi ('.$maxRevisions.' kali).');
                }

                $log = TicketLog::create([
                    'ticket_id' => $locked->id,
                    'admin_id' => null,
                    'aksi' => 'need_revision',
                    'catatan' => $request->catatan,
                    'timestamp' => $at,
                ]);
                $locked->revision_count++;
                TicketWorkQueue::place($locked, 'need_revision', $at);

                foreach ($request->file('general_attachments', []) as $file) {
                    if (! $file instanceof UploadedFile || ! $file->isValid()) {
                        continue;
                    }

                    $path = Storage::disk('attachments')->putFileAs(
                        "ticket-attachments/{$locked->id}",
                        $file->getPathname(),
                        $file->hashName()
                    );
                    TicketAttachment::create([
                        'ticket_id' => $locked->id,
                        'field_id' => null,
                        'ticket_log_id' => $log->id,
                        'file_path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'file_size' => $file->getSize(),
                        'wajib' => false,
                    ]);
                }
            });
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $notifiedAdmins = Admin::whereHas('units', function ($query) use ($ticket) {
            $query->where('units.id', $ticket->subUnit->unit_id);
        })->get();

        if ($notifiedAdmins->isNotEmpty()) {
            Notification::send($notifiedAdmins, new RevisionRequestedNotification($ticket, $request->catatan));
        } else {
            Notification::send(new AnonymousNotifiable, new RevisionRequestedNotification($ticket, $request->catatan));
        }

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.revision_requested');

        return redirect()->back()->with('success', 'Permintaan revisi berhasil dikirim.');
    }

    public function laporKembaliAlat(Request $request, Ticket $ticket)
    {
        $user = auth()->user();
        $isAllowedRecipient = $ticket->penerima_alat_user_id !== null && (int) $ticket->penerima_alat_user_id === (int) $user->id;
        if (! $ticket->isOwnedByUser($user) && ! $isAllowedRecipient) {
            abort(403, 'Kamu tidak memiliki akses untuk melaporkan pengembalian alat tiket ini.');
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
                $user,
                $validated['catatan_pengajuan_kembali'] ?? null,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Laporan pengembalian alat berhasil dikirim. Menunggu konfirmasi operator.'])
            : redirect()->back()->with('success', 'Laporan pengembalian alat berhasil dikirim. Menunggu konfirmasi operator.');
    }

    public function finishBookingEarly(Request $request, Ticket $ticket)
    {
        $user = auth()->user();
        if (! $user || ! $ticket->isOwnedByUser($user)) {
            abort(403, 'Kamu tidak memiliki akses untuk menyelesaikan booking ruangan pada tiket ini.');
        }

        $validated = $request->validate([
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            BookingService::finishEarly($ticket, $user, $validated['catatan'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->with('error', $e->getMessage());
        }

        $msg = 'Pemakaian ruangan berhasil diselesaikan. Ruangan sekarang berstatus Tersedia di Live Monitor.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg])
            : redirect()->back()->with('success', $msg);
    }

    public function confirmBooking(Request $request, Ticket $ticket)
    {
        $user = auth()->user();
        if (! $user || ! BookingService::isTicketRequester($ticket, $user)) {
            abort(403, 'Hanya pembuat pengajuan yang dapat mengirim konfirmasi pemakaian atau pembatalan.');
        }

        $validated = $request->validate([
            'confirmation_type' => 'required|string|in:'.BookingService::USER_CONFIRM_USE.','.BookingService::USER_CONFIRM_CANCEL,
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            BookingService::recordUserConfirmation(
                $ticket,
                $user,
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
        if ((int) $ticket->user_id !== (int) auth()->id()) {
            abort(403);
        }

        $msg = 'Konfirmasi serah-terima dan pengembalian alat hanya dapat dilakukan oleh operator/admin.';

        return $request->expectsJson()
            ? response()->json(['message' => $msg], 403)
            : redirect()->back()->with('error', $msg);
    }
}
