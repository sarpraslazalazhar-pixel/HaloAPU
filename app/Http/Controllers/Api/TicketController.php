<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ChatAttachment;
use App\Models\FormField;
use App\Models\RoomVehicleBooking;
use App\Models\SlaConfig;
use App\Models\SubUnit;
use App\Models\SystemConfig;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use App\Models\User;
use App\Notifications\BrowserNotification;
use App\Notifications\RevisionRequestedNotification;
use App\Notifications\TicketCommentPushNotification;
use App\Notifications\TicketCreatedAdminNotification;
use App\Notifications\TicketCreatedUserNotification;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class TicketController extends Controller
{
    /**
     * Display a listing of user tickets with optional filters.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        TicketWorkQueue::syncOpenWorkHoursThrottled();

        $relations = [
            'subUnit.formFields',
            'assignedAdmin',
            'user',
            'slaTracking',
            'booking',
            'csat',
            'createdByAdmin',
            'diserahkanOlehAdmin:id,name,username',
            'penerimaAlatUser:id,name,username',
            'diterimaKembaliOlehAdmin:id,name,username',
            'logs' => fn ($q) => $q->whereIn('aksi', ['alat_diserahkan', 'pengajuan_kembali_alat', 'alat_dikembalikan'])->with('attachments'),
        ];

        $isAdmin = $user instanceof Admin;
        $canViewEquipmentLoans = false;
        $isEquipmentLoanManager = false;
        $isPersonalFacilityTab = false;
        $peminjamanAlatCount = 0;
        $myPendingReturnCount = 0;
        $facilityActiveCount = 0;
        $tab = 'masuk';
        $loanStage = null;
        $loanStageCounts = [];
        $facilityType = 'semua';
        $facilityStage = 'aktif';
        $now = Carbon::now();

        if ($isAdmin) {
            $isEquipmentLoanManager = EquipmentLoanService::isLoanManager($user);
            $isPersonalFacilityTab = EquipmentLoanService::usesPersonalFacilityTab($user);
            $canViewEquipmentLoans = EquipmentLoanService::canViewLoanTab($user);
            $peminjamanAlatCount = $canViewEquipmentLoans
                ? EquipmentLoanService::countActiveFacilityTabForAdmin($user, $now)
                : 0;
            $myPendingReturnCount = EquipmentLoanService::scopeBorrowedByAdmin(Ticket::query(), $user)
                ->whereIn(DB::raw('LOWER(tickets.status)'), Ticket::WORKLOAD_FINISHED_STATUSES)
                ->whereNotNull('diserahkan_at')
                ->whereNull('dikembalikan_at')
                ->count();

            $requestedTab = $request->query('tab', 'masuk');
            $tab = in_array($requestedTab, ['masuk', 'saya_ajukan', 'mine', 'peminjaman_alat'], true)
                ? $requestedTab
                : 'masuk';
            if ($tab === 'peminjaman_alat' && ! $canViewEquipmentLoans) {
                $tab = 'masuk';
            }
        } else {
            $requestedTab = $request->query('tab', 'semua');
            $tab = in_array($requestedTab, ['semua', 'peminjaman_fasilitas'], true)
                ? $requestedTab
                : 'semua';

            $requestedFacilityType = $request->query('facility_type', 'semua');
            $facilityType = in_array($requestedFacilityType, ['semua', 'alat', 'monitor'], true)
                ? $requestedFacilityType
                : 'semua';

            $requestedFacilityStage = $request->query('facility_stage', 'aktif');
            $facilityStage = in_array($requestedFacilityStage, ['aktif', 'riwayat', 'semua'], true)
                ? $requestedFacilityStage
                : 'aktif';

            $matchedAdminIds = Ticket::matchedAdminIdsForUser($user);
            $applyFacilityUserScope = function (Builder $q) use ($user, $matchedAdminIds): void {
                $q->where('tickets.user_id', $user->id)
                    ->orWhere('tickets.penerima_alat_user_id', $user->id);
                if (! empty($matchedAdminIds)) {
                    $q->orWhereIn('tickets.created_by_admin_id', $matchedAdminIds);
                }
            };

            $facilityActiveCount = Ticket::query()
                ->where($applyFacilityUserScope)
                ->whereNotIn('status', ['reject', 'dibatalkan'])
                ->where(function (Builder $q) use ($now): void {
                    $q->where(function (Builder $loanQ): void {
                        EquipmentLoanService::scopeLoanTickets($loanQ)
                            ->whereIn(DB::raw('LOWER(tickets.status)'), Ticket::WORKLOAD_FINISHED_STATUSES)
                            ->whereNull('dikembalikan_at');
                    })->orWhereHas('booking', function (Builder $bookingQ) use ($now): void {
                        $bookingQ->whereNotIn('status', BookingService::INACTIVE_BOOKING_STATUSES)
                            ->where('tanggal_selesai', '>', $now);
                    });
                })
                ->count();
        }

        if ($isAdmin && $tab === 'peminjaman_alat') {
            $loanBaseQuery = EquipmentLoanService::scopeVisibleFacilityTabTicketsForAdmin(Ticket::query(), $user)
                ->whereNotIn('tickets.status', ['reject', 'dibatalkan']);

            $this->applyIndexSearchAndDateFilters($loanBaseQuery, $request);

            $loanStageCounts = EquipmentLoanService::computeFacilityTabStageCounts(
                $loanBaseQuery,
                $isPersonalFacilityTab,
                $now,
            );

            $requestedStage = $request->query('loan_stage');
            $loanStage = in_array($requestedStage, ['aktif', 'menunggu_konfirmasi', 'menunggu_diserahkan', 'sedang_dipinjam', 'dikembalikan', 'semua'], true)
                ? $requestedStage
                : 'aktif';

            $loanQuery = EquipmentLoanService::applyFacilityTabStageFilter(
                clone $loanBaseQuery,
                $loanStage,
                $isPersonalFacilityTab,
                $now,
            )->with($relations);

            $loanItems = $loanQuery->get()->map(function (Ticket $t) use ($now): Ticket {
                $t->setAttribute(
                    'loan_summary',
                    EquipmentLoanService::isLoanTicket($t)
                        ? EquipmentLoanService::extractLoanSummary($t, $now)
                        : null,
                );

                return $t;
            });

            $sortedLoanItems = EquipmentLoanService::sortFacilityTabTickets(
                $loanItems,
                $loanStage,
                $user,
                $now,
            );

            $perPage = max(1, (int) $request->get('per_page', 15));
            $currentPage = LengthAwarePaginator::resolveCurrentPage();
            $tickets = (new LengthAwarePaginator(
                $sortedLoanItems->slice(($currentPage - 1) * $perPage, $perPage)->values(),
                $sortedLoanItems->count(),
                $perPage,
                $currentPage,
                ['path' => $request->url()]
            ))->withQueryString();
        } elseif (! $isAdmin && $tab === 'peminjaman_fasilitas') {
            $matchedAdminIds = Ticket::matchedAdminIdsForUser($user);
            $query = Ticket::with($relations)->where(function (Builder $q) use ($user, $matchedAdminIds): void {
                $q->where('tickets.user_id', $user->id)
                    ->orWhere('tickets.penerima_alat_user_id', $user->id);
                if (! empty($matchedAdminIds)) {
                    $q->orWhereIn('tickets.created_by_admin_id', $matchedAdminIds);
                }
            });

            if ($facilityType === 'alat') {
                EquipmentLoanService::scopeLoanTickets($query);
            } elseif ($facilityType === 'monitor') {
                $query->whereHas('booking', fn (Builder $bq) => $bq->whereRaw('LOWER(tipe) != ?', ['alat']));
            } else {
                $query->where(function (Builder $q): void {
                    EquipmentLoanService::scopeLoanTickets($q)
                        ->orWhereHas('booking');
                });
            }

            if ($facilityStage === 'aktif') {
                $query->whereNotIn('status', ['reject', 'dibatalkan'])
                    ->where(function (Builder $q) use ($now): void {
                        $q->where(function (Builder $loanQ): void {
                            EquipmentLoanService::scopeLoanTickets($loanQ)->whereNull('dikembalikan_at');
                        })->orWhereHas('booking', function (Builder $bookingQ) use ($now): void {
                            $bookingQ->whereNotIn('status', BookingService::INACTIVE_BOOKING_STATUSES)
                                ->where('tanggal_selesai', '>', $now);
                        });
                    });
            } elseif ($facilityStage === 'riwayat') {
                $query->where(function (Builder $q) use ($now): void {
                    $q->whereIn('status', ['reject', 'dibatalkan'])
                        ->orWhere(function (Builder $loanQ): void {
                            EquipmentLoanService::scopeLoanTickets($loanQ)->whereNotNull('dikembalikan_at');
                        })
                        ->orWhereHas('booking', function (Builder $bookingQ) use ($now): void {
                            $bookingQ->where('status', 'selesai')
                                ->orWhere('tanggal_selesai', '<=', $now);
                        });
                });
            }

            $this->applyIndexSearchAndDateFilters($query, $request);

            $facilityItems = $query->orderBy('created_at', 'desc')->get();
            if ($facilityStage === 'aktif') {
                $facilityItems = $facilityItems->sort(function (Ticket $a, Ticket $b) use ($user, $now): int {
                    $rank = function (Ticket $t) use ($user, $now): int {
                        if (BookingService::canFinishEarly($t, $user, $now)) {
                            return 0;
                        }
                        if (EquipmentLoanService::isLoanTicket($t)
                            && EquipmentLoanService::canReportReturn($t, $user)
                            && $t->diserahkan_at !== null) {
                            return 1;
                        }
                        if ($t->pengembalian_diajukan_at !== null && $t->dikembalikan_at === null) {
                            return 2;
                        }

                        return 3;
                    };

                    $rA = $rank($a);
                    $rB = $rank($b);
                    if ($rA !== $rB) {
                        return $rA <=> $rB;
                    }

                    return ($b->created_at?->timestamp ?? 0) <=> ($a->created_at?->timestamp ?? 0);
                })->values();
            }

            $perPage = max(1, (int) $request->get('per_page', 15));
            $currentPage = LengthAwarePaginator::resolveCurrentPage();
            $tickets = (new LengthAwarePaginator(
                $facilityItems->slice(($currentPage - 1) * $perPage, $perPage)->values(),
                $facilityItems->count(),
                $perPage,
                $currentPage,
                ['path' => $request->url()]
            ))->withQueryString();
        } else {
            $query = Ticket::with($relations);

            if ($isAdmin) {
                if ($tab === 'saya_ajukan' || $tab === 'mine') {
                    $query->submittedBy($user);
                } else {
                    // Tiket yang diajukan admin sendiri tetap tampil di daftar utama.
                    $query->accessibleBy($user);
                }
            } else {
                $query->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                    $matchedAdminIds = Ticket::matchedAdminIdsForUser($user);
                    if (! empty($matchedAdminIds)) {
                        $q->orWhereIn('created_by_admin_id', $matchedAdminIds);
                    }
                });
            }

            $this->applyIndexSearchAndDateFilters($query, $request);

            // Filter by status
            if ($request->has('status') && ! empty($request->status)) {
                $status = $request->status;
                if (is_string($status)) {
                    $status = str_contains($status, ',') ? explode(',', $status) : [$status];
                }
                if (is_array($status)) {
                    $query->whereIn('status', $status);
                } else {
                    $query->where('status', $status);
                }
            }

            $tickets = $query->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 15));
        }

        // Transform tickets to match flutter app model
        $formattedTickets = $tickets->getCollection()->map(function ($ticket) use ($user) {
            return $this->formatTicket($ticket, $user);
        });

        $meta = [
            'current_page' => $tickets->currentPage(),
            'last_page' => $tickets->lastPage(),
            'per_page' => $tickets->perPage(),
            'total' => $tickets->total(),
        ];

        if ($isAdmin) {
            $meta['can_view_equipment_loans'] = $canViewEquipmentLoans;
            $meta['is_equipment_loan_manager'] = $isEquipmentLoanManager;
            $meta['is_personal_facility_tab'] = $isPersonalFacilityTab;
            $meta['loan_tab_label'] = $isPersonalFacilityTab ? 'Pinjam & Fasilitas' : 'Peminjaman Alat';
            $meta['peminjaman_alat_count'] = $peminjamanAlatCount;
            $meta['my_pending_return_count'] = $myPendingReturnCount;
            $meta['current_tab'] = $tab;
            if ($tab === 'peminjaman_alat') {
                $meta['loan_stage'] = $loanStage;
                $meta['loan_stage_counts'] = $loanStageCounts;
            }
        } else {
            $meta['current_tab'] = $tab;
            $meta['facility_active_count'] = $facilityActiveCount;
            if ($tab === 'peminjaman_fasilitas') {
                $meta['facility_type'] = $facilityType;
                $meta['facility_stage'] = $facilityStage;
            }
        }

        return response()->json([
            'data' => $formattedTickets,
            'meta' => $meta,
        ], 200);
    }

    private function applyIndexSearchAndDateFilters(Builder $query, Request $request): void
    {
        if ($request->has('search') && ! empty($request->search)) {
            $keyword = trim((string) $request->search);
            $cleanId = str_replace(['#', '-', ' '], '', $keyword);

            $query->where(function ($q) use ($keyword, $cleanId) {
                if (! empty($cleanId)) {
                    $q->where('id', 'like', "%{$cleanId}%");
                }
                $q->orWhere('form_data', 'like', "%{$keyword}%")
                    ->orWhereHas('subUnit', function ($subQuery) use ($keyword) {
                        $subQuery->where('nama_layanan', 'like', "%{$keyword}%")
                            ->orWhere('deskripsi', 'like', "%{$keyword}%")
                            ->orWhere('monitor_kategori', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('unit', function ($unitQuery) use ($keyword) {
                        $unitQuery->where('nama_unit', 'like', "%{$keyword}%")
                            ->orWhere('deskripsi', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('user', function ($userQuery) use ($keyword) {
                        $userQuery->where('name', 'like', "%{$keyword}%")
                            ->orWhere('username', 'like', "%{$keyword}%");
                    })
                    ->orWhereHas('assignedAdmin', function ($adminQuery) use ($keyword) {
                        $adminQuery->where('name', 'like', "%{$keyword}%")
                            ->orWhere('username', 'like', "%{$keyword}%");
                    });
            });
        }

        if ($request->has('date_from') && $request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->has('date_to') && $request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
    }

    /**
     * Store a newly created ticket.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $rawIdempKey = trim((string) $request->header('X-Idempotency-Key', ''));
        $idempCacheKey = null;
        $idempLock = null;

        if ($rawIdempKey !== '' && preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $rawIdempKey) === 1) {
            $actorKey = ($user instanceof Admin ? 'admin:' : 'user:').$user->getAuthIdentifier();
            $idempCacheKey = 'api_ticket_idemp:'.sha1($actorKey.'|'.$rawIdempKey);

            $existingTicketId = Cache::get($idempCacheKey);
            if ($existingTicketId) {
                $existingTicket = Ticket::with(['subUnit', 'assignedAdmin', 'user', 'createdByAdmin'])
                    ->find($existingTicketId);
                if ($existingTicket) {
                    return response()->json([
                        'data' => $this->formatTicket($existingTicket),
                        'message' => 'Tiket berhasil dibuat',
                    ], 200);
                }
            }

            $idempLock = Cache::lock($idempCacheKey.':lock', 30);
            if (! $idempLock->get()) {
                return response()->json([
                    'message' => 'Permintaan pembuatan tiket sedang diproses. Mohon tunggu sebentar.',
                ], 409);
            }
        }

        try {
            if ($idempCacheKey !== null) {
                $existingTicketId = Cache::get($idempCacheKey);
                if ($existingTicketId) {
                    $existingTicket = Ticket::with(['subUnit', 'assignedAdmin', 'user', 'createdByAdmin'])
                        ->find($existingTicketId);
                    if ($existingTicket) {
                        return response()->json([
                            'data' => $this->formatTicket($existingTicket),
                            'message' => 'Tiket berhasil dibuat',
                        ], 200);
                    }
                }
            }

            // form_data might be a JSON string if sent via FormData
            $formData = $request->input('form_data');
            if (is_string($formData)) {
                $decoded = json_decode($formData, true);
                if (is_array($decoded)) {
                    $formData = $decoded;
                }
            }
            if (! is_array($formData)) {
                $formData = [];
            }

            $validated = $request->validate([
                'sub_unit_id' => 'required|integer',
                'priority' => SlaConfig::priorityValidationRule(),
            ]);

            $subUnit = SubUnit::find($validated['sub_unit_id']);
            if (! $subUnit) {
                return response()->json(['message' => 'Layanan (sub unit) tidak ditemukan.'], 404);
            }

            // Validate file attachments before saving (supports nested attachments[fieldId][] arrays)
            $uploadedAttachments = $request->file('attachments');
            if (! empty($uploadedAttachments)) {
                $flatFiles = [];
                foreach (is_array($uploadedAttachments) ? $uploadedAttachments : [$uploadedAttachments] as $files) {
                    foreach (is_array($files) ? $files : [$files] as $f) {
                        if ($f instanceof UploadedFile) {
                            $flatFiles[] = $f;
                        }
                    }
                }
                if ($flatFiles !== []) {
                    Validator::make(
                        ['files' => $flatFiles],
                        ['files.*' => UploadValidation::attachmentRules(3072)],
                        UploadValidation::messages('files.*', 3)
                    )->validate();
                }
            }

            $apiFields = $subUnit->formFields()->orderBy('urutan')->get();
            if ($missingFieldResponse = $this->validateRequiredApiFields($apiFields, $formData, $uploadedAttachments)) {
                return $missingFieldResponse;
            }
            $formData = FormFieldDateValidator::validateAndNormalize($apiFields, $formData);
            $window = TicketSlaSchedule::window(TicketSlaSchedule::inputs($subUnit, $apiFields, $formData));
            $formDeadline = TicketSlaSchedule::extensionDeadline(TicketSlaSchedule::extensionInput($subUnit, $apiFields, $formData));

            // Check asset schedule & conflict BEFORE creating ticket/storing files if monitored
            if ($subUnit->is_monitored) {
                BookingService::resolveBookingForCreation(
                    $subUnit,
                    $formData,
                    $apiFields,
                    lockForUpdate: false,
                );
            }

            $slaCalculator = new SlaCalculator;
            $isWorkingHours = $slaCalculator->isWithinWorkingHours(now());
            $initialStatus = $isWorkingHours ? 'open' : 'pending';

            $ticket = DB::transaction(function () use (
                $request,
                $user,
                $validated,
                $subUnit,
                $apiFields,
                $formData,
                $isWorkingHours,
                $initialStatus,
                $slaCalculator,
                $window, $formDeadline
            ) {
                $ticket = new Ticket;

                if ($user instanceof Admin) {
                    $matchedUser = User::where('username', $user->username)
                        ->orWhere('email', $user->email)
                        ->first();
                    $ticket->user_id = $matchedUser?->id;
                    $ticket->created_by_admin_id = $user->id;
                } else {
                    $ticket->user_id = $user->id;
                    $ticket->created_by_admin_id = null;
                }
                $ticket->divisi_id = $user->divisi_id ?? null;
                $ticket->org_unit_id = $user->org_unit_id ?? null;
                $ticket->jabatan_id = $user->jabatan_id ?? null;
                $ticket->sub_unit_id = $validated['sub_unit_id'];
                $ticket->unit_id = $subUnit->unit_id;
                $ticket->form_data = $formData;
                $ticket->status = $initialStatus;
                $ticket->assignment_resume_status = $isWorkingHours ? null : 'open';
                $ticket->priority = SlaConfig::normalizePriority($validated['priority'] ?? null);
                $ticket->source = 'mobile';
                $ticket->save();

                // Handle file attachments (supports nested attachments[fieldId][] arrays)
                $uploadedAttachments = $request->file('attachments');
                if (! empty($uploadedAttachments) && is_array($uploadedAttachments)) {
                    foreach ($uploadedAttachments as $fieldId => $files) {
                        $filesArr = is_array($files) ? $files : [$files];
                        foreach ($filesArr as $file) {
                            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                                continue;
                            }
                            $originalName = $file->getClientOriginalName() ?: 'attachment';
                            $ext = $file->getClientOriginalExtension()
                                ?: (UploadValidation::extensionForMime($file->getMimeType()) ?: ($file->guessExtension() ?: ''));
                            if (! str_contains($originalName, '.') && $ext !== '') {
                                $baseName = $originalName === 'attachment'
                                    ? (str_starts_with(strtolower((string) $file->getMimeType()), 'image/') ? 'foto_' : 'lampiran_').time()
                                    : $originalName;
                                $originalName = $baseName.'.'.$ext;
                            }
                            $path = $file->store("ticket-attachments/{$ticket->id}", 'attachments');
                            TicketAttachment::create([
                                'ticket_id' => $ticket->id,
                                'field_id' => is_numeric($fieldId) ? (int) $fieldId : null,
                                'file_path' => $path,
                                'original_name' => $originalName,
                                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                                'file_size' => $file->getSize(),
                            ]);
                        }
                    }
                }

                // Create initial log
                TicketLog::create([
                    'ticket_id' => $ticket->id,
                    'admin_id' => $user instanceof Admin ? $user->id : null,
                    'aksi' => 'dibuat',
                    'catatan' => 'Tiket dibuat oleh '.($user->name ?? $user->username),
                    'timestamp' => now(),
                ]);

                $slaCalculator->createTracking($ticket, $window, $formDeadline);

                // Integrasi Live Monitor (Booking Aset Generik)
                if ($subUnit && $subUnit->is_monitored) {
                    $bookingPayload = BookingService::resolveBookingForCreation(
                        $subUnit,
                        $formData,
                        $apiFields,
                        lockForUpdate: true,
                    );

                    RoomVehicleBooking::create([
                        'ticket_id' => $ticket->id,
                        'tipe' => $bookingPayload['tipe'],
                        'nama_aset' => $bookingPayload['asset_name'],
                        'tanggal_mulai' => $bookingPayload['start'],
                        'tanggal_selesai' => $bookingPayload['end'],
                        'status' => 'open',
                    ]);
                }

                return $ticket;
            });

            if ($idempCacheKey !== null) {
                Cache::put($idempCacheKey, $ticket->id, now()->addHours(24));
            }

            // Notify admins and user (outside transaction)
            try {
                if ($ticket->user) {
                    $ticket->user->notify(new TicketCreatedUserNotification($ticket));
                }
            } catch (\Exception $e) {
                // Silently ignore notification errors
            }
            $this->notifyAdminsNewTicket($ticket);

            app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.created');
            $ticket->load(['subUnit', 'assignedAdmin', 'user', 'createdByAdmin']);

            return response()->json([
                'data' => $this->formatTicket($ticket),
                'message' => 'Tiket berhasil dibuat',
            ], 201);
        } finally {
            $idempLock?->release();
        }
    }

    /**
     * Memeriksa visibilitas field dinamis termasuk rantai parent bersarang.
     *
     * @param  array<string, FormField>  $fieldsById
     * @param  array<string, mixed>  $formData
     * @param  array<string, bool>  $visited
     */
    private static function isApiFieldVisible(
        FormField $field,
        array $fieldsById,
        array $formData,
        array &$visited = []
    ): bool {
        if (! $field->parent_field_id) {
            return true;
        }

        $idKey = (string) $field->id;
        if (isset($visited[$idKey])) {
            return false;
        }
        $visited[$idKey] = true;

        $parent = $fieldsById[(string) $field->parent_field_id] ?? null;
        if ($parent !== null && ! self::isApiFieldVisible($parent, $fieldsById, $formData, $visited)) {
            return false;
        }

        return FormFieldDateValidator::isFieldVisible($field, $formData);
    }

    /**
     * Validasi field & lampiran wajib yang tampil pada formulir mobile API.
     *
     * @param  \Illuminate\Support\Collection<int, FormField>  $apiFields
     * @param  array<string, mixed>  $formData
     */
    private function validateRequiredApiFields(
        $apiFields,
        array $formData,
        mixed $uploadedAttachments
    ): ?\Illuminate\Http\JsonResponse {
        $fieldsById = $apiFields->keyBy(fn (FormField $field) => (string) $field->id)->all();
        $attachmentsMap = is_array($uploadedAttachments) ? $uploadedAttachments : [];

        foreach ($apiFields as $field) {
            if (! $field->wajib || $field->tipe_field === 'info_peraturan') {
                continue;
            }

            if (! self::isApiFieldVisible($field, $fieldsById, $formData)) {
                continue;
            }

            $fieldKey = (string) $field->id;

            if ($field->isUpload()) {
                $rawFiles = $attachmentsMap[$fieldKey] ?? $attachmentsMap[(int) $field->id] ?? null;
                $files = is_array($rawFiles) ? $rawFiles : ($rawFiles !== null ? [$rawFiles] : []);
                $hasValidUpload = collect($files)->contains(
                    fn ($f) => $f instanceof UploadedFile && $f->isValid()
                );

                if (! $hasValidUpload) {
                    $message = "Lampiran \"{$field->label}\" wajib diunggah.";

                    return response()->json([
                        'message' => $message,
                        'errors' => [
                            'attachments.'.$fieldKey => [$message],
                        ],
                    ], 422);
                }

                continue;
            }

            $value = array_key_exists($fieldKey, $formData) ? $formData[$fieldKey] : null;
            $isEmpty = match (true) {
                $value === null => true,
                is_string($value) => trim($value) === '',
                is_array($value) => $value === [],
                is_bool($value) => $value === false,
                default => false,
            };

            if ($isEmpty) {
                $message = "Field \"{$field->label}\" wajib diisi.";

                return response()->json([
                    'message' => $message,
                    'errors' => [
                        'form_data.'.$fieldKey => [$message],
                    ],
                ], 422);
            }
        }

        return null;
    }

    /**
     * Display the specified ticket with full details.
     */
    public function show(string $id, Request $request)
    {
        $user = $request->user();

        $ticket = Ticket::with([
            'subUnit.formFields',
            'unit',
            'assignedAdmin',
            'user',
            'createdByAdmin',
            'diserahkanOlehAdmin:id,name,username',
            'penerimaAlatUser:id,name,username',
            'diterimaKembaliOlehAdmin:id,name,username',
            'booking',
            'attachments',
            'csat',
            'slaTracking',
            'logs' => function ($q) {
                $q->orderBy('timestamp', 'desc');
            },
            'logs.admin',
            'logs.attachments',
            'logs.chatMessage.attachments',
            'editHistories.editor',
        ])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        // Verify ownership
        $isAdmin = $user instanceof Admin;
        if ($isAdmin && ! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }
        if (! $isAdmin) {
            $isAllowedRecipient = $ticket->penerima_alat_user_id !== null && (int) $ticket->penerima_alat_user_id === (int) $user->id;
            if (! $ticket->isOwnedByUser($user) && ! $isAllowedRecipient) {
                return response()->json(['message' => 'Akses ditolak'], 403);
            }
        }

        $beforeState = [
            $ticket->status,
            $ticket->work_hours_resume_status,
            $ticket->assignment_queued_at?->toIso8601String(),
            $ticket->assignment_resume_status,
        ];
        $ticket = TicketWorkQueue::syncTicketIfWorkHoursOpen($ticket);
        $afterState = [
            $ticket->status,
            $ticket->work_hours_resume_status,
            $ticket->assignment_queued_at?->toIso8601String(),
            $ticket->assignment_resume_status,
        ];
        if ($afterState !== $beforeState) {
            $ticket->load([
                'subUnit.formFields',
                'unit',
                'assignedAdmin',
                'user',
                'createdByAdmin',
                'diserahkanOlehAdmin:id,name,username',
                'penerimaAlatUser:id,name,username',
                'diterimaKembaliOlehAdmin:id,name,username',
                'booking',
                'attachments',
                'csat',
                'slaTracking',
                'logs' => fn ($q) => $q->orderBy('timestamp', 'desc'),
                'logs.admin',
                'logs.attachments',
                'logs.chatMessage.attachments',
                'editHistories.editor',
            ]);
        }

        // Get form fields for label mapping
        $formFields = FormField::where('sub_unit_id', $ticket->sub_unit_id)
            ->orderBy('urutan')
            ->get();

        $maxRevisions = (int) SystemConfig::getValue('max_revisions', 5);

        // Build detailed response
        $responseData = $this->formatTicket($ticket, $user);

        // Add extra detail fields
        $responseData['formFields'] = $formFields->map(function ($field) {
            return [
                'id' => $field->id,
                'label' => $field->label,
                'type' => $field->tipe_field,
                'required' => (bool) $field->wajib,
                'options' => $field->opsi ?? [],
                'parentFieldId' => $field->parent_field_id,
                'triggerValue' => $field->trigger_value,
                'restrict_to_submission_month' => $field->isRestrictedToSubmissionMonth(),
                'allow_past_dates' => $field->allowsPastDates(),
            ];
        });

        $operators = Admin::whereHas('units', function ($query) use ($ticket) {
            $query->where('units.id', $ticket->subUnit?->unit_id ?? $ticket->unit_id);
        })->get(['id', 'name', 'username']);

        $responseData['operators'] = $operators->map(function ($admin) {
            return [
                'id' => $admin->id,
                'name' => $admin->name ?? $admin->username,
            ];
        });

        $responseData['formData'] = $ticket->form_data ?? [];
        $responseData['work_hours'] = TicketWorkQueue::workHoursFor($ticket, $user);

        $responseData['editHistories'] = $ticket->editHistories->map(fn ($h) => $h->toPayload())->values();
        $responseData['canEditForm'] = $isAdmin
            && in_array(strtolower((string) $ticket->status), TicketFormEditor::EDITABLE_STATUSES, true)
            && $ticket->isAccessibleBy($user);

        $responseData['attachments'] = $ticket->attachments->map(function ($att) {
            $name = $att->original_name ?: 'attachment';
            if (! str_contains($name, '.')) {
                $ext = UploadValidation::extensionForMime($att->mime_type);
                if ($ext !== '') {
                    $name = $name.'.'.$ext;
                }
            }

            return [
                'id' => $att->id,
                'fieldId' => $att->field_id,
                'fileName' => $name,
                'mimeType' => $att->mime_type ?: 'application/octet-stream',
                'fileSize' => $att->file_size,
                'path' => 'storage/'.$att->file_path,
                'url' => url('storage/'.$att->file_path),
            ];
        });

        $responseData['logs'] = $ticket->logs->map(function ($log) {
            $chatMessage = $log->relationLoaded('chatMessage') ? $log->chatMessage : null;

            // A linked chat message owns the visible body; a soft-deleted one
            // hides the bubble while the audit row and its files stay.
            if ($chatMessage && $chatMessage->trashed() && $log->aksi === 'balasan') {
                return null;
            }

            $body = $chatMessage
                ? ($chatMessage->body ?: ($chatMessage->attachments->isNotEmpty() ? '[Lampiran Chat]' : ''))
                : $log->catatan;

            $attachments = $chatMessage
                ? $chatMessage->attachments->map(function ($att) {
                    $name = $att->file_name ?: 'attachment';

                    return [
                        'id' => $att->id,
                        'fileName' => $name,
                        'mimeType' => $att->file_type ?: 'application/octet-stream',
                        'path' => 'storage/'.$att->file_path,
                        'url' => url('storage/'.$att->file_path),
                    ];
                })
                : $log->attachments->map(function ($att) {
                    $name = $att->original_name ?: 'attachment';
                    if (! str_contains($name, '.')) {
                        $ext = UploadValidation::extensionForMime($att->mime_type);
                        if ($ext !== '') {
                            $name = $name.'.'.$ext;
                        }
                    }

                    return [
                        'id' => $att->id,
                        'fileName' => $name,
                        'mimeType' => $att->mime_type ?: 'application/octet-stream',
                        'path' => 'storage/'.$att->file_path,
                        'url' => url('storage/'.$att->file_path),
                    ];
                });

            return [
                'id' => $log->id,
                'action' => $log->aksi,
                'note' => $body,
                'is_edited' => (bool) ($chatMessage?->is_edited ?? $log->is_edited),
                'edited_at' => ($chatMessage?->edited_at ?? $log->edited_at)?->toIso8601String(),
                'adminId' => $log->admin_id ? (int) $log->admin_id : null,
                'adminName' => $log->admin ? $log->admin->name : null,
                'createdAt' => $log->timestamp ? $log->timestamp->toIso8601String() : $log->created_at?->toIso8601String(),
                'isFromAdmin' => $log->admin_id !== null,
                'attachments' => $attachments->values(),
            ];
        })->filter()->values();

        $responseData['csat'] = $ticket->csat ? [
            'rating' => $ticket->csat->rating,
            'comment' => $ticket->csat->komentar,
            'createdAt' => $ticket->csat->created_at->toIso8601String(),
        ] : null;

        $responseData['maxRevisions'] = $maxRevisions;
        $responseData['revisionCount'] = $ticket->revision_count ?? 0;
        $responseData['isResultAccepted'] = (bool) $ticket->is_result_accepted;
        $responseData['isRevisionEnabled'] = $ticket->subUnit ? (bool) $ticket->subUnit->is_revision_enabled : false;
        $responseData['isSubmittedByMe'] = $isAdmin
            ? $ticket->isSubmittedBy($user)
            : ((int) $ticket->user_id === (int) $user->id);
        $responseData['hasActiveBooking'] = (bool) (
            $ticket->booking
            && ! in_array(strtolower((string) $ticket->booking->status), ['dibatalkan', 'reject', 'selesai'], true)
            && (! $ticket->booking->tanggal_selesai || Carbon::parse($ticket->booking->tanggal_selesai)->isFuture())
        );

        return response()->json(['data' => $responseData], 200);
    }

    /**
     * Reply to a ticket.
     */
    public function reply(Request $request, string $id)
    {
        $user = $request->user();

        $isAdmin = $user instanceof Admin;

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $isAdmin && ! $ticket->isOwnedByUser($user)) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        if ($isAdmin && ! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        if (in_array($ticket->status, ['solve', 'selesai', 'reject', 'dibatalkan'])) {
            return response()->json(['message' => 'Tidak dapat membalas tiket yang sudah selesai atau dibatalkan'], 422);
        }

        $request->validate([
            'catatan' => 'required_without:attachments|nullable|string|max:1000',
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => UploadValidation::attachmentRules(3072),
        ], UploadValidation::messages('attachments.*', 3, 3));

        $storedPaths = [];

        try {
            $log = DB::transaction(function () use ($ticket, $isAdmin, $user, $request, &$storedPaths) {
                $log = TicketChatBridgeService::createReplyLog(
                    $ticket,
                    $isAdmin ? $user : null,
                    filled($request->catatan) ? $request->catatan : '[Lampiran Tiket]'
                );

                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $file) {
                        if (! $file || ! $file->isValid()) {
                            continue;
                        }

                        $path = $file->store("ticket-attachments/{$ticket->id}", 'attachments');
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

        // Notify admins / user
        if (! $isAdmin) {
            TicketChatBridgeService::notifyReplyRecipients($ticket, null, $log->catatan);
        } else {
            TicketChatBridgeService::notifyReplyRecipients($ticket, $user, $log->catatan);
            try {
                $ticket->user?->notify(new BrowserNotification(
                    "Balasan Tiket #{$ticket->formatted_id}",
                    'Admin '.($user->name ?? $user->username).' membalas tiket Anda',
                    "/tiket/{$ticket->id}"
                ));
            } catch (\Throwable $e) {
            }
        }

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.replied');

        return response()->json([
            'data' => [
                'id' => $log->id,
                'action' => $log->aksi,
                'note' => $log->catatan,
                'is_edited' => (bool) ($log->is_edited ?? false),
                'edited_at' => $log->edited_at?->toIso8601String(),
                'adminId' => $log->admin_id ? (int) $log->admin_id : null,
                'adminName' => $isAdmin ? $user->name : null,
                'createdAt' => $log->timestamp->toIso8601String(),
                'isFromAdmin' => $isAdmin,
            ],
            'message' => 'Balasan berhasil dikirim',
        ], 201);
    }

    /**
     * Edit an existing ticket reply (`aksi = balasan`) owned by the authenticated actor.
     */
    public function updateReply(Request $request, string $id, int $logId, TicketChatBridgeService $bridge)
    {
        $user = $request->user();
        $isAdmin = $user instanceof Admin;

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $isAdmin && ! $ticket->isOwnedByUser($user)) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        if ($isAdmin && ! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        $log = TicketLog::where('id', $logId)
            ->where('ticket_id', $ticket->id)
            ->first();

        if (! $log) {
            return response()->json(['message' => 'Komentar tidak ditemukan'], 404);
        }

        if (strtolower((string) $log->aksi) !== 'balasan') {
            return response()->json(['message' => 'Log sistem tidak dapat diedit'], 422);
        }

        if ($isAdmin) {
            if ($log->admin_id === null || (int) $log->admin_id !== (int) $user->id) {
                return response()->json(['message' => 'Kamu hanya dapat mengedit komentarmu sendiri'], 403);
            }
        } elseif ($log->admin_id !== null) {
            return response()->json(['message' => 'Kamu tidak berhak mengedit komentar admin'], 403);
        }

        if (TicketChatBridgeService::isTicketClosed($ticket)) {
            return response()->json(['message' => 'Tiket sudah ditutup, komentar tidak dapat diedit.'], 422);
        }

        $validated = $request->validate([
            'catatan' => ['required', 'string', 'max:5000'],
        ]);

        if (trim($validated['catatan']) === '') {
            return response()->json([
                'message' => 'Komentar tidak boleh kosong.',
                'errors' => ['catatan' => ['Komentar tidak boleh kosong.']],
            ], 422);
        }

        try {
            $updated = $bridge->editTicketLog($ticket, $log, $validated['catatan']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'action' => $updated->aksi,
                'note' => $updated->catatan,
                'is_edited' => (bool) $updated->is_edited,
                'edited_at' => $updated->edited_at?->toIso8601String(),
                'adminId' => $updated->admin_id ? (int) $updated->admin_id : null,
                'adminName' => $updated->admin?->name,
                'createdAt' => $updated->timestamp?->toIso8601String(),
                'isFromAdmin' => $updated->admin_id !== null,
            ],
            'message' => 'Komentar berhasil diperbarui',
        ], 200);
    }

    /**
     * Cancel a ticket (only if status is 'open').
     */
    public function cancel(Request $request, string $id)
    {
        $user = $request->user();

        $ticket = Ticket::with('booking')
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        $isAdmin = $user instanceof Admin;
        $isCreator = $isAdmin
            ? $ticket->isSubmittedBy($user)
            : ((int) $ticket->user_id === (int) $user->id);
        $canAccess = $isCreator || ($isAdmin && $ticket->isAccessibleBy($user));

        if (! $canAccess) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        $targetStatus = $isCreator ? 'dibatalkan' : 'reject';
        $catatan = $isCreator
            ? 'Tiket dibatalkan oleh '.($user->name ?? $user->username)
            : 'Tiket ditolak/dibatalkan oleh Admin '.($user->name ?? $user->username);

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) use ($user, $isAdmin, $isCreator, $targetStatus, $catatan) {
                $locked->loadMissing('booking');

                if (in_array(strtolower((string) $locked->status), ['selesai', 'solve', 'dibatalkan', 'reject'], true)) {
                    throw new \InvalidArgumentException('Tiket yang sudah selesai, ditolak, atau dibatalkan tidak dapat dibatalkan.');
                }

                if ($locked->booking?->tanggal_selesai && $at->gte($locked->booking->tanggal_selesai)) {
                    throw new \InvalidArgumentException('Masa peminjaman telah berakhir, tidak dapat dibatalkan.');
                }

                if (! ($isAdmin && $isCreator)) {
                    $booking = $locked->booking;
                    $canCancelBooking = ! $isAdmin
                        && $booking
                        && $at->lt($booking->tanggal_mulai)
                        && ! in_array($booking->status, ['dibatalkan', 'reject', 'selesai'], true);

                    if (! $locked->isOpenForCancellation() && ! $canCancelBooking) {
                        throw new \InvalidArgumentException('Hanya tiket dengan status Open yang bisa dibatalkan');
                    }
                }

                $locked->update(['status' => $targetStatus]);
                $locked->booking?->update(['status' => $targetStatus]);

                TicketLog::create([
                    'ticket_id' => $locked->id,
                    'admin_id' => $isAdmin ? $user->id : null,
                    'aksi' => $targetStatus,
                    'catatan' => $catatan,
                    'timestamp' => $at,
                ]);
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (! $isCreator) {
            try {
                $ticket->load('user');
                if ($ticket->user && class_exists(\App\Notifications\TicketStatusUpdatedNotification::class)) {
                    $ticket->user->notify(new \App\Notifications\TicketStatusUpdatedNotification($ticket, $catatan));
                }
            } catch (\Throwable $e) {
            }
        }

        app(SparcIntegrationService::class)->notifyIfEligible(
            $ticket,
            $isCreator ? 'ticket.cancelled' : 'ticket.status_updated'
        );

        return response()->json([
            'message' => $isCreator ? 'Tiket berhasil dibatalkan' : 'Tiket berhasil ditolak',
            'data' => $this->formatTicket($ticket->fresh()),
        ]);
    }

    /**
     * Cancel room/vehicle booking by Admin.
     */
    public function cancelBooking(Request $request, string $id)
    {
        $admin = $request->user();
        if (! $admin instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat membatalkan booking aset'], 403);
        }

        $ticket = Ticket::with(['subUnit', 'booking'])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket || ! $ticket->isAccessibleBy($admin)) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        $isCreator = $ticket->isSubmittedBy($admin);
        $targetStatus = $isCreator ? 'dibatalkan' : 'reject';

        $catatan = $request->input('catatan') ?: (
            $isCreator
                ? 'Booking dibatalkan oleh pengaju dan aset telah dibebaskan.'
                : 'Booking ditolak oleh Admin dan aset telah dibebaskan.'
        );

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) use ($admin, $targetStatus, $catatan) {
                $booking = $locked->booking;
                if (! $booking) {
                    throw new \InvalidArgumentException('Tidak ada data booking untuk tiket ini.');
                }

                $booking->update(['status' => $targetStatus]);
                $locked->update(['status' => $targetStatus]);

                TicketLog::create([
                    'ticket_id' => $locked->id,
                    'admin_id' => $admin->id,
                    'aksi' => $targetStatus,
                    'catatan' => $catatan,
                    'timestamp' => $at,
                ]);
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (! $isCreator) {
            try {
                $ticket->load('user');
                if ($ticket->user && class_exists(\App\Notifications\TicketStatusUpdatedNotification::class)) {
                    $ticket->user->notify(new \App\Notifications\TicketStatusUpdatedNotification($ticket, $catatan));
                }
            } catch (\Throwable $e) {
            }
        }

        return response()->json([
            'success' => true,
            'message' => $isCreator
                ? 'Booking berhasil dibatalkan. Aset seketika tersedia kembali di Live Monitor.'
                : 'Booking ditolak. Aset seketika tersedia kembali di Live Monitor.',
            'data' => $this->formatTicket($ticket->fresh()),
        ]);
    }

    /**
     * Accept ticket result.
     */
    public function acceptResult(Request $request, string $id)
    {
        $user = $request->user();

        $ticket = Ticket::with('subUnit')
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        $isAdmin = $user instanceof Admin;
        $isOwner = $isAdmin
            ? $ticket->isSubmittedBy($user)
            : ((int) $ticket->user_id === (int) $user->id);

        if (! $isOwner) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        if ($ticket->status !== 'solve') {
            return response()->json(['message' => 'Tiket tidak dalam status selesai'], 422);
        }

        $ticket->update(['is_result_accepted' => true]);

        TicketLog::create([
            'ticket_id' => $ticket->id,
            'admin_id' => null,
            'aksi' => 'accepted',
            'catatan' => 'Hasil akhir diterima oleh user.',
            'timestamp' => now(),
        ]);

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.result_accepted');

        return response()->json([
            'message' => 'Hasil telah diterima',
        ]);
    }

    /**
     * Request revision on a solved ticket.
     */
    public function requestRevision(Request $request, string $id)
    {
        $user = $request->user();

        $ticket = Ticket::with('subUnit')
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        $isAdmin = $user instanceof Admin;
        $isOwner = $isAdmin
            ? $ticket->isSubmittedBy($user)
            : ((int) $ticket->user_id === (int) $user->id);

        if (! $isOwner) {
            return response()->json(['message' => 'Tiket tidak ditemukan atau akses ditolak'], 404);
        }

        if ($ticket->status !== 'solve') {
            return response()->json(['message' => 'Tiket tidak dalam status selesai'], 422);
        }

        if ($ticket->subUnit && ! $ticket->subUnit->is_revision_enabled) {
            return response()->json(['message' => 'Fitur revisi tidak diaktifkan untuk jenis layanan ini'], 422);
        }

        $maxRevisions = (int) SystemConfig::getValue('max_revisions', 5);

        if ($ticket->revision_count >= $maxRevisions) {
            return response()->json([
                'message' => 'Kamu telah mencapai batas maksimal revisi ('.$maxRevisions.' kali)',
            ], 422);
        }

        $request->validate([
            'catatan' => 'required|string|max:1000',
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => UploadValidation::attachmentRules(3072),
        ], UploadValidation::messages('attachments.*', 3, 3));

        try {
            $ticket = TicketWorkQueue::mutate($ticket, null, function (Ticket $locked, Carbon $at) use ($request, $maxRevisions) {
                if ($locked->status !== 'solve') {
                    throw new \InvalidArgumentException('Tiket tidak dalam status selesai');
                }
                if ($locked->revision_count >= $maxRevisions) {
                    throw new \InvalidArgumentException('Kamu telah mencapai batas maksimal revisi ('.$maxRevisions.' kali)');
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

                foreach ($request->file('attachments', []) as $file) {
                    if (! $file || ! $file->isValid()) {
                        continue;
                    }

                    $path = $file->store("ticket-attachments/{$locked->id}", 'attachments');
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
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Notify admins
        $notifiedAdmins = Admin::whereHas('units', function ($query) use ($ticket) {
            $query->where('units.id', $ticket->subUnit->unit_id);
        })->get();

        if ($notifiedAdmins->isNotEmpty()) {
            Notification::send($notifiedAdmins, new RevisionRequestedNotification($ticket, $request->catatan));
        }

        app(SparcIntegrationService::class)->notifyIfEligible($ticket, 'ticket.revision_requested');

        return response()->json([
            'message' => 'Permintaan revisi berhasil dikirim',
        ]);
    }

    /**
     * Assign operator to ticket (Admin only).
     */
    public function assignOperator(Request $request, string $id)
    {
        $user = $request->user();
        if (! $user instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat menugaskan operator tiket'], 403);
        }

        if (! $user->hasRole(['superadmin', 'super_admin', 'Super Admin']) && ! $user->isCoordinator()) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk menugaskan operator'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        $validated = $request->validate([
            'admin_id' => 'nullable|integer|exists:admins,id',
        ]);

        $adminId = isset($validated['admin_id']) ? (int) $validated['admin_id'] : null;
        $operator = $adminId !== null ? Admin::find($adminId) : null;
        if ($adminId !== null && ! $operator) {
            return response()->json(['message' => 'Petugas tidak ditemukan.'], 422);
        }

        try {
            $assigned = TicketWorkQueue::assign($ticket, $operator, $user);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $queued = $assigned->assignment_queued_at !== null && (int) $ticket->assigned_admin_id !== $adminId;

        return response()->json([
            'message' => $queued ? 'Tiket masuk antrean petugas.' : ($operator ? 'Operator berhasil ditugaskan' : 'Penugasan operator berhasil dilepas'),
            'data' => $this->formatTicket($assigned->load(['subUnit', 'assignedAdmin', 'user'])),
        ]);
    }

    /**
     * Change ticket status (Admin only).
     */
    public function changeStatus(Request $request, string $id)
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat mengubah status tiket'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk mengubah status tiket ini.'], 403);
        }
        $request->validate([
            'status' => 'required|in:open,on_proses,solve,reject,dibatalkan,pending',
            'catatan' => 'nullable|string|max:1000',
            'general_attachments' => 'nullable|array|max:3',
            'general_attachments.*' => UploadValidation::attachmentRules(3072),
        ], UploadValidation::messages('general_attachments.*', 3, 3));

        try {
            TicketStatusService::applyTransition(
                $ticket,
                $request->status,
                $request->catatan,
                $user,
                $request->file('general_attachments') ?? []
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $fresh = $ticket->fresh();

        return response()->json([
            'message' => $fresh->assignment_queued_at !== null
                ? 'Tiket dimasukkan ke antrean petugas dan akan otomatis diproses saat giliran tiba.'
                : 'Status tiket berhasil diperbarui',
            'data' => $this->formatTicket($fresh),
        ]);
    }

    /**
     * Enqueue a pending assigned ticket into operator's work queue (Admin only).
     */
    public function enqueuePending(Request $request, string $id)
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat memasukkan tiket ke antrean'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk mengelola tiket ini.'], 403);
        }

        $canEnqueue = $user->hasRole(['superadmin', 'Super Admin', 'super_admin', 'Superadmin'])
            || $user->isCoordinator()
            || $user->checkPermissionTo('akses-assign-operator')
            || ($ticket->assigned_admin_id !== null && (int) $ticket->assigned_admin_id === (int) $user->id);

        if (! $canEnqueue) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk memasukkan tiket ini ke antrean.'], 403);
        }

        try {
            $updated = TicketWorkQueue::enqueuePending($ticket, $user);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $queued = $updated->assignment_queued_at !== null;

        return response()->json([
            'message' => $queued
                ? 'Tiket berhasil dimasukkan ke antrean petugas.'
                : 'Slot petugas kosong; tiket langsung diaktifkan untuk dikerjakan.',
            'data' => $this->formatTicket($updated->fresh(['subUnit', 'assignedAdmin', 'user'])),
        ]);
    }

    /**
     * Activate a queued ticket immediately by pausing the operator's current active ticket to the front of the queue (Admin only).
     */
    public function activateFromQueue(Request $request, string $id)
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat menukar tiket antrean'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk mengelola tiket ini.'], 403);
        }

        $canSwap = $user->hasRole(['superadmin', 'Super Admin', 'super_admin', 'Superadmin'])
            || $user->isCoordinator()
            || $user->checkPermissionTo('akses-assign-operator')
            || ($ticket->assigned_admin_id !== null && (int) $ticket->assigned_admin_id === (int) $user->id);

        if (! $canSwap) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk menukar tiket antrean ini.'], 403);
        }

        try {
            $updated = TicketWorkQueue::swapWithActive($ticket, $user);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Tiket antrean berhasil dijadikan tiket aktif.',
            'data' => $this->formatTicket($updated->fresh(['subUnit', 'assignedAdmin', 'user'])),
        ]);
    }

    /**
     * Lanjutkan tiket yang ditunda jam kerja (petugas saja).
     */
    public function resumeWork(Request $request, string $id)
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat melanjutkan tiket'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $ticket->isAccessibleBy($user)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk tiket ini.'], 403);
        }
        if ($ticket->assigned_admin_id === null || (int) $ticket->assigned_admin_id !== (int) $user->id) {
            return response()->json(['message' => 'Hanya petugas yang ditugaskan yang dapat melanjutkan tiket ini.'], 403);
        }

        try {
            $ticket = TicketWorkQueue::resumeAfterHours($ticket, $user, new SlaCalculator);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Tiket dilanjutkan.',
            'data' => $this->formatTicket($ticket->fresh()),
        ]);
    }

    /**
     * Format a ticket for API response.
     */
    private function formatTicket(Ticket $ticket, mixed $viewer = null): array
    {
        $flutterStatus = match (strtolower($ticket->status)) {
            'open' => 'open',
            'on_proses' => 'on_proses',
            'solve', 'selesai' => 'solve',
            'reject' => 'reject',
            'dibatalkan' => 'dibatalkan',
            'pending' => 'pending',
            'need_revision' => 'need_revision',
            default => 'open'
        };

        // Eager-load or resolve form field labels if available
        $formData = $ticket->form_data ?? [];
        $resolvedFormData = [];
        if (is_array($formData) && ! empty($formData)) {
            $ticket->loadMissing('subUnit.formFields');
            $formFields = $ticket->subUnit?->formFields;
            if ($formFields && $formFields->isNotEmpty()) {
                $fieldMap = $formFields->pluck('label', 'id')->toArray();
                foreach ($formData as $k => $v) {
                    $keyLabel = $fieldMap[$k] ?? (string) $k;
                    $resolvedFormData[$keyLabel] = $v;
                }
            } else {
                $resolvedFormData = $formData;
            }
        } else {
            $resolvedFormData = $formData;
        }
        $ticket->loadMissing([
            'subUnit.formFields',
            'slaTracking',
            'booking',
            'csat',
            'diserahkanOlehAdmin:id,name,username',
            'penerimaAlatUser:id,name,username',
            'diterimaKembaliOlehAdmin:id,name,username',
            'logs.attachments',
        ]);
        $sla = $ticket->slaTracking;

        $endDT = null;
        if ($ticket->booking && $ticket->booking->tanggal_selesai) {
            $endDT = Carbon::parse($ticket->booking->tanggal_selesai);
        } else {
            $formData = $ticket->form_data ?? [];
            if (is_array($formData)) {
                $dateVal = null;
                $timeVal = null;
                foreach ($formData as $k => $v) {
                    if (!is_string($v)) continue;
                    $vTrim = trim($v);
                    if (!$dateVal && preg_match('/^\d{4}-\d{2}-\d{2}$/', $vTrim)) {
                        $dateVal = $vTrim;
                    }
                    if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $vTrim)) {
                        $timeVal = $vTrim;
                    }
                }
                if ($dateVal) {
                    try {
                        $endDT = Carbon::parse($dateVal . ' ' . ($timeVal ?? '23:59:59'));
                    } catch (\Throwable $e) {}
                }
            }
        }
        $isBookingPast = $endDT ? now()->gt($endDT) : false;
        $isKendaraan = str_contains(strtolower($ticket->subUnit?->nama_layanan ?? ''), 'kendaraan')
            || str_contains(strtolower($ticket->subUnit?->monitor_kategori ?? ''), 'kendaraan');

        $wajibKembali = (bool) ($ticket->subUnit?->wajib_kembali || str_contains(strtolower($ticket->subUnit?->nama_layanan ?? ''), 'alat'));
        if ($isKendaraan) {
            $wajibKembali = !$isBookingPast || $ticket->dikembalikan_at !== null;
        }

        $isLoan = EquipmentLoanService::isLoanTicket($ticket);
        $loanSummary = $isLoan ? EquipmentLoanService::extractLoanSummary($ticket) : null;
        $loanAttachments = $isLoan
            ? EquipmentLoanService::extractLoanAttachments($ticket)
            : ['serah' => [], 'pengajuan_kembali' => [], 'kembali' => []];
        $mapLoanAttachments = fn (array $items): array => array_map(fn (array $att): array => [
            'id' => $att['id'],
            'fileName' => $att['file_name'],
            'mimeType' => $att['mime_type'] ?: 'application/octet-stream',
            'fileSize' => $att['file_size'],
            'path' => $att['path'],
            'url' => $att['url'],
        ], $items);

        $canManageLoan = $viewer instanceof Admin
            && $isLoan
            && EquipmentLoanService::canManageLoanTicket($ticket, $viewer);
        $canLaporKembali = $isLoan
            && ($viewer instanceof User || $viewer instanceof Admin)
            && EquipmentLoanService::canReportReturn($ticket, $viewer);
        $isFinishedLoan = EquipmentLoanService::isFinishedStatus($ticket->status);
        $bookingSummary = BookingService::extractBookingSummary(
            $ticket,
            ($viewer instanceof User || $viewer instanceof Admin) ? $viewer : null
        );
        $isMyLoan = $viewer instanceof Admin && $isLoan && EquipmentLoanService::isBorrowedByAdmin($ticket, $viewer);
        $needsMyReturn = $viewer instanceof Admin && $isLoan && EquipmentLoanService::needsPersonalReturn($ticket, $viewer);

        $responseDeadlineStr = $sla?->sla_response_deadline
            ? Carbon::parse($sla->sla_response_deadline)->translatedFormat('d M Y, H:i')
            : null;
        $resolutionDeadlineStr = $sla?->sla_resolution_deadline
            ? Carbon::parse($sla->sla_resolution_deadline)->translatedFormat('d M Y, H:i')
            : null;

        $isSlaPaused = $sla?->paused_at !== null || strtolower($ticket->status) === 'pending';
        $slaNow = now()->timestamp;
        $isResponseBreached = $sla && ($sla->is_response_breached
            || (! $isSlaPaused && ! $sla->responded_at && $sla->sla_response_deadline && $slaNow > $sla->sla_response_deadline->timestamp));
        $isResolutionBreached = $sla && ($sla->is_resolution_breached
            || (! $isSlaPaused && ! $sla->resolved_at && $sla->sla_resolution_deadline && $slaNow > $sla->sla_resolution_deadline->timestamp));
        $isSlaBreached = $isResponseBreached || $isResolutionBreached;

        return [
            'id' => $ticket->formatted_id ?? (string) $ticket->id,
            'title' => $ticket->judul,
            'description' => is_array($resolvedFormData) ? json_encode($resolvedFormData) : (is_array($ticket->form_data) ? json_encode($ticket->form_data) : ($ticket->form_data ?? '')),
            'category' => $ticket->subUnit ? $ticket->subUnit->nama_layanan : 'General',
            'status' => $flutterStatus,
            'createdAt' => $ticket->created_at->toIso8601String(),
            'requesterName' => $ticket->user ? ($ticket->user->name ?? $ticket->user->username ?? '') : ($ticket->createdByAdmin ? ($ticket->createdByAdmin->name ?? $ticket->createdByAdmin->username ?? 'Admin') : ''),
            'assignedTo' => $ticket->assignedAdmin ? $ticket->assignedAdmin->name : null,
            'source' => $ticket->source ?? 'web',
            'priority' => $ticket->priority,
            'sla_response_time' => $responseDeadlineStr,
            'sla_resolution_time' => $resolutionDeadlineStr,
            'sla_response_deadline' => $sla?->sla_response_deadline ? (is_string($sla->sla_response_deadline) ? $sla->sla_response_deadline : $sla->sla_response_deadline->toIso8601String()) : null,
            'sla_resolution_deadline' => $sla?->sla_resolution_deadline ? (is_string($sla->sla_resolution_deadline) ? $sla->sla_resolution_deadline : $sla->sla_resolution_deadline->toIso8601String()) : null,
            'is_sla_breached' => $isSlaBreached,
            'is_sla_paused' => $isSlaPaused,
            'is_queued' => $ticket->assignment_queued_at !== null,
            'diserahkan_at' => $ticket->diserahkan_at ? $ticket->diserahkan_at->format('d M Y, H:i') : null,
            'diserahkan_oleh' => $ticket->diserahkanOlehAdmin ? ($ticket->diserahkanOlehAdmin->name ?: $ticket->diserahkanOlehAdmin->username) : null,
            'penerima_alat_user_id' => $ticket->penerima_alat_user_id ? (int) $ticket->penerima_alat_user_id : null,
            'penerima_alat' => $ticket->penerima_alat,
            'kondisi_serah' => $ticket->kondisi_serah,
            'catatan_serah' => $ticket->catatan_serah,
            'pengembalian_diajukan_at' => $ticket->pengembalian_diajukan_at ? $ticket->pengembalian_diajukan_at->format('d M Y, H:i') : null,
            'catatan_pengajuan_kembali' => $ticket->catatan_pengajuan_kembali,
            'dikembalikan_at' => $ticket->dikembalikan_at ? $ticket->dikembalikan_at->format('d M Y, H:i') : null,
            'diterima_kembali_oleh' => $ticket->diterimaKembaliOlehAdmin ? ($ticket->diterimaKembaliOlehAdmin->name ?: $ticket->diterimaKembaliOlehAdmin->username) : null,
            'kondisi_kembali' => $ticket->kondisi_kembali,
            'catatan_kembali' => $ticket->catatan_kembali,
            'status_peminjaman' => $loanSummary['status_peminjaman'] ?? null,
            'alat_text' => $loanSummary['alat_text'] ?? null,
            'rentang_waktu' => $loanSummary['rentang_waktu'] ?? null,
            'can_serahkan' => $canManageLoan && $isFinishedLoan && $ticket->diserahkan_at === null && $ticket->dikembalikan_at === null,
            'can_lapor_kembali' => $canLaporKembali,
            'can_kembalikan' => $canManageLoan && $isFinishedLoan && $ticket->dikembalikan_at === null,
            'lampiran_serah' => $mapLoanAttachments($loanAttachments['serah']),
            'lampiran_pengajuan_kembali' => $mapLoanAttachments($loanAttachments['pengajuan_kembali']),
            'lampiran_kembali' => $mapLoanAttachments($loanAttachments['kembali']),
            'wajib_kembali' => (bool) $wajibKembali,
            'is_booking_past' => (bool) $isBookingPast,
            'booking_end_time' => $endDT?->toIso8601String(),
            'is_equipment_loan' => $isLoan,
            'has_booking' => $bookingSummary !== null,
            'booking_id' => $bookingSummary['booking_id'] ?? null,
            'booking_nama_aset' => $bookingSummary['nama_aset'] ?? null,
            'booking_tipe' => $bookingSummary['tipe'] ?? null,
            'booking_status' => $bookingSummary['status'] ?? null,
            'booking_status_label' => $bookingSummary['status_label'] ?? null,
            'booking_waktu' => $bookingSummary['waktu'] ?? null,
            'booking_start_iso' => $bookingSummary['tanggal_mulai_iso'] ?? null,
            'booking_end_iso' => $bookingSummary['tanggal_selesai_iso'] ?? null,
            'can_finish_booking_early' => (bool) ($bookingSummary['can_finish_early'] ?? false),
            'booking_user_confirmation_status' => $bookingSummary['user_confirmation_status'] ?? null,
            'booking_user_confirmation_label' => $bookingSummary['user_confirmation_label'] ?? null,
            'booking_user_confirmation_note' => $bookingSummary['user_confirmation_note'] ?? null,
            'booking_user_confirmed_at' => $bookingSummary['user_confirmed_at'] ?? null,
            'booking_user_confirmed_by' => $bookingSummary['user_confirmed_by'] ?? null,
            'can_confirm_booking_use' => (bool) ($bookingSummary['can_confirm_use'] ?? false),
            'can_confirm_booking_cancel' => (bool) ($bookingSummary['can_confirm_cancel'] ?? false),
            'is_my_loan' => $isMyLoan,
            'needs_my_return' => $needsMyReturn,
            'csat' => $ticket->csat ? [
                'rating' => (int) $ticket->csat->rating,
                'comment' => $ticket->csat->komentar,
                'createdAt' => $ticket->csat->created_at?->toIso8601String(),
            ] : null,
            'replies' => [],
        ];
    }

    /**
     * Notify admins about a new ticket.
     */
    private function notifyAdminsNewTicket(Ticket $ticket)
    {
        try {
            $ticket->loadMissing(['subUnit', 'user']);
            $notifiedAdmins = Admin::where(function ($q) use ($ticket) {
                $q->whereHas('units', function ($query) use ($ticket) {
                    $query->where('units.id', $ticket->unit_id ?? $ticket->subUnit?->unit_id);
                })->orWhereHas('roles', function ($roleQuery) {
                    $roleQuery->whereIn('name', ['Super Admin', 'superadmin', 'super_admin']);
                });
            })->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'Operator');
            })->get();

            if ($notifiedAdmins->isNotEmpty()) {
                Notification::send($notifiedAdmins, new TicketCreatedAdminNotification($ticket));
            } else {
                Notification::send(new AnonymousNotifiable, new TicketCreatedAdminNotification($ticket));
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Gagal mengirim notifikasi admin tiket baru #{$ticket->id}: ".$e->getMessage());
        }
    }

    /**
     * Notify admins about a ticket reply.
     */
    private function notifyAdminsReply(Ticket $ticket, $user, string $message)
    {
        try {
            $ticket->loadMissing('subUnit');
            $notifiedAdmins = Admin::whereHas('units', function ($query) use ($ticket) {
                $query->where('units.id', $ticket->subUnit?->unit_id);
            })->orWhereHas('roles', function ($q) {
                $q->whereIn('name', ['superadmin', 'Super Admin']);
            })->get();

            if ($notifiedAdmins->isNotEmpty() && class_exists(TicketCommentPushNotification::class)) {
                $senderName = $user->name ?? $user->username;
                $url = route('admin.tiket.show', $ticket->id);
                Notification::send($notifiedAdmins, new TicketCommentPushNotification($ticket, $senderName, $message, $url));
            }
        } catch (\Exception $e) {
            // Silently ignore notification errors
        }
    }

    public function serveAttachment(Request $request)
    {
        $path = $request->validate(['path' => 'required|string|max:2048'])['path'];
        $path = preg_replace('/^(storage\/|public\/|\/)+/', '', $path);
        abort_if($path === '' || str_contains($path, '\\') || preg_match('~[\x00-\x1f\x7f]|(?:^|/)\.\.?(?:/|$)~', $path), 404);

        if (preg_match('~^avatars/[^/]+\.(?:png|jpe?g|webp|gif)$~i', $path)) {
            $disk = Storage::disk('public');
            abort_unless($disk->exists($path), 404);

            return $disk->response($path, headers: ['X-Content-Type-Options' => 'nosniff']);
        }

        $actor = $request->user();
        $attachment = TicketAttachment::with('ticket')->where('file_path', $path)->first();
        if ($attachment) {
            $ticket = $attachment->ticket;
            abort_unless($ticket && match (true) {
                $actor instanceof User => $ticket->isOwnedByUser($actor) || (int) $ticket->penerima_alat_user_id === (int) $actor->id,
                $actor instanceof Admin => $actor->hasRole(['Admin', 'admin']) || $ticket->isAccessibleBy($actor),
                default => false,
            }, 403);

            return DocumentContentService::streamInlineOrDownload($path, $attachment->original_name ?: basename($path), $attachment->mime_type);
        }

        $attachment = ChatAttachment::with('message.conversation')->where('file_path', $path)->firstOrFail();
        $conversation = $attachment->message?->conversation;
        abort_unless($conversation, 404);
        Gate::forUser($actor)->authorize('view', $conversation);

        return DocumentContentService::streamInlineOrDownload($path, $attachment->file_name ?: basename($path), $attachment->file_type);
    }

    /**
     * List recipient options for equipment loan handover (Admin only).
     */
    public function loanRecipientOptions(Request $request)
    {
        $user = $request->user();

        if (! $user instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat mengakses daftar penerima alat'], 403);
        }

        $ticketId = $request->filled('ticket_id') ? (int) $request->query('ticket_id') : null;
        $search = $request->query('search');

        return response()->json([
            'data' => EquipmentLoanService::searchRecipientOptions(
                $user,
                is_string($search) ? $search : null,
                $ticketId
            ),
        ], 200);
    }

    /**
     * Mark equipment as handed over to borrower (Admin only).
     */
    public function serahkanAlat(Request $request, string $id)
    {
        $admin = $request->user();

        if (! $admin instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat menandai serah-terima alat'], 403);
        }

        $ticket = Ticket::with(['subUnit', 'booking'])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! EquipmentLoanService::canManageLoanTicket($ticket, $admin)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk mengelola serah-terima alat tiket ini.'], 403);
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
            $updated = EquipmentLoanService::markAsHandedOver(
                $ticket,
                $admin,
                isset($validated['penerima_alat_user_id']) ? (int) $validated['penerima_alat_user_id'] : null,
                $validated['kondisi_serah'] ?? 'baik',
                $validated['catatan_serah'] ?? null,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Alat berhasil ditandai sudah diserahkan',
            'data' => $this->formatTicket($updated, $admin),
        ], 200);
    }

    /**
     * Report equipment as returned by requester (User or non-handler Admin requester).
     */
    public function laporKembaliAlat(Request $request, string $id)
    {
        $user = $request->user();

        $ticket = Ticket::with(['subUnit', 'booking'])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        $authorized = $user instanceof Admin
            ? (EquipmentLoanService::isBorrowedByAdmin($ticket, $user) && ! EquipmentLoanService::canManageLoanTicket($ticket, $user))
            : ($user instanceof User && ($ticket->isOwnedByUser($user) || ($ticket->penerima_alat_user_id !== null && (int) $ticket->penerima_alat_user_id === (int) $user->id)));

        if (! $authorized) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk melaporkan pengembalian alat tiket ini.'], 403);
        }

        $validated = $request->validate([
            'catatan_pengajuan_kembali' => 'nullable|string|max:1000',
            'catatan' => 'nullable|string|max:1000',
            'lampiran' => 'nullable|array|max:3',
            'lampiran.*' => UploadValidation::attachmentRules(3072),
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => UploadValidation::attachmentRules(3072),
        ], array_merge(
            UploadValidation::messages('lampiran.*', 3, 3),
            UploadValidation::messages('attachments.*', 3, 3)
        ));

        $catatan = $validated['catatan_pengajuan_kembali'] ?? ($validated['catatan'] ?? null);

        $files = $request->file('lampiran');
        if (empty($files)) {
            $files = $request->file('attachments', []);
        }
        $files = is_array($files) ? $files : ($files ? [$files] : []);

        try {
            $updated = EquipmentLoanService::reportReturnByRequester(
                $ticket,
                $user,
                $catatan,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Laporan pengembalian alat berhasil dikirim. Menunggu konfirmasi operator.',
            'data' => $this->formatTicket($updated, $user),
        ], 200);
    }

    /**
     * Mark asset / equipment as returned.
     */
    public function kembalikanAlat(Request $request, string $id)
    {
        $admin = $request->user();

        if (! $admin instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat menandai pengembalian aset/alat'], 403);
        }

        $ticket = Ticket::with(['subUnit', 'booking'])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! EquipmentLoanService::canManageLoanTicket($ticket, $admin)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk mengelola pengembalian alat tiket ini.'], 403);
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
            $updated = EquipmentLoanService::markAsReturned(
                $ticket,
                $admin,
                $validated['kondisi_kembali'] ?? 'baik',
                $validated['catatan_kembali'] ?? null,
                $files
            );
        } catch (\InvalidArgumentException|\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Alat/aset berhasil ditandai sudah dikembalikan',
            'data' => $this->formatTicket($updated, $admin),
        ], 200);
    }

    /**
     * Finish an active approved room booking early (syncs with Live Monitor).
     */
    public function finishBookingEarly(Request $request, string $id)
    {
        $user = $request->user();

        $ticket = Ticket::with(['subUnit', 'booking'])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        $authorized = ($user instanceof Admin || $user instanceof User)
            && BookingService::canActorFinish($ticket, $user);

        if (! $authorized) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses untuk menyelesaikan booking ruangan ini.'], 403);
        }

        $validated = $request->validate([
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            $updated = BookingService::finishEarly($ticket, $user, $validated['catatan'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pemakaian ruangan berhasil diselesaikan. Ruangan seketika berstatus Tersedia di Live Monitor.',
            'data' => $this->formatTicket($updated, $user),
        ], 200);
    }

    /**
     * Record user confirmation (usage or cancellation info) for a room/vehicle booking (info-only).
     */
    public function confirmBooking(Request $request, string $id)
    {
        $actor = $request->user();

        $ticket = Ticket::with(['subUnit', 'booking'])
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        $authorized = ($actor instanceof Admin || $actor instanceof User)
            && BookingService::isTicketRequester($ticket, $actor);

        if (! $authorized) {
            return response()->json(['message' => 'Hanya pembuat pengajuan yang dapat mengirim konfirmasi pemakaian atau pembatalan.'], 403);
        }

        $validated = $request->validate([
            'confirmation_type' => 'required|string|in:'.BookingService::USER_CONFIRM_USE.','.BookingService::USER_CONFIRM_CANCEL,
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            $updated = BookingService::recordUserConfirmation(
                $ticket,
                $actor,
                $validated['confirmation_type'],
                $validated['catatan'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $msg = $validated['confirmation_type'] === BookingService::USER_CONFIRM_CANCEL
            ? 'Informasi pembatalan berhasil dikirim ke petugas / Admin GA dan Superadmin.'
            : 'Konfirmasi pemakaian berhasil dikirim ke petugas / Admin GA dan Superadmin.';

        return response()->json([
            'success' => true,
            'message' => $msg,
            'data' => $this->formatTicket($updated, $actor),
        ], 200);
    }

    public function updateForm(Request $request, string $id)
    {
        $admin = $request->user();

        if (! $admin instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat mengedit formulir tiket'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))->orWhere('id', $id)->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $ticket->isAccessibleBy($admin)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses ke tiket ini.'], 403);
        }

        $formData = $request->input('form_data', []);
        if (is_string($formData)) {
            $formData = json_decode($formData, true) ?: [];
        }

        $validated = $request->validate([
            'priority' => 'nullable|string',
            'edit_reason' => 'required|string|min:5|max:500',
        ]);

        if (! is_array($formData)) {
            return response()->json(['message' => 'Data formulir tidak valid'], 422);
        }

        $history = TicketFormEditor::apply(
            $ticket,
            $formData,
            $validated['priority'] ?? null,
            $validated['edit_reason'],
            $admin
        );

        if (! $history) {
            return response()->json(['message' => 'Tidak ada data yang berubah.'], 422);
        }

        $ticket = $ticket->fresh(['subUnit', 'assignedAdmin', 'user', 'booking', 'editHistories.editor']);

        return response()->json([
            'message' => 'Formulir tiket berhasil diperbarui.',
            'data' => $this->formatTicket($ticket, $admin),
            'editHistories' => $ticket->editHistories->map(fn ($h) => $h->toPayload())->values(),
        ]);
    }

    /**
     * Change ticket priority.
     */
    public function changePriority(Request $request, string $id)
    {
        $admin = $request->user();

        if (! $admin instanceof Admin) {
            return response()->json(['message' => 'Hanya Admin yang dapat mengubah prioritas tiket'], 403);
        }

        $ticket = Ticket::where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        if (! $ticket->isAccessibleBy($admin)) {
            return response()->json(['message' => 'Kamu tidak memiliki hak akses ke tiket ini.'], 403);
        }

        $validated = $request->validate([
            'priority' => SlaConfig::priorityValidationRule(required: true),
        ]);

        $newPriority = SlaConfig::normalizePriority($validated['priority']);

        $ticket = DB::transaction(function () use ($ticket, $newPriority, $admin) {
            $ticket = Ticket::lockForUpdate()->findOrFail($ticket->id);
            $oldPriority = $ticket->priority;

            if ($oldPriority !== $newPriority) {
                $ticket->update(['priority' => $newPriority]);
                $sla = $ticket->slaTracking()->lockForUpdate()->first();
                if ($sla) {
                    $sla->setRelation('ticket', $ticket);
                    (new SlaCalculator)->updatePriorityDeadlines($sla);
                }
            }

            TicketLog::create([
                'ticket_id' => $ticket->id,
                'admin_id' => $admin->id,
                'aksi' => 'update_priority',
                'catatan' => 'Prioritas diubah dari '.($oldPriority ?? 'Belum diset')." menjadi $newPriority oleh Admin ".($admin->name ?: $admin->username),
                'timestamp' => now(),
            ]);

            return $ticket;
        });

        return response()->json([
            'success' => true,
            'message' => 'Prioritas berhasil diubah',
            'data' => $this->formatTicket($ticket->fresh()),
        ], 200);
    }
}
