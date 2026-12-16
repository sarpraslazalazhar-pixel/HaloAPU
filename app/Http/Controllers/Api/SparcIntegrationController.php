<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketLog;
use App\Notifications\SparcPublishLinkReminderNotification;
use App\Services\DocumentContentService;
use App\Services\SparcIntegrationService;
use App\Services\TicketChatBridgeService;
use App\Services\TicketStatusService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SparcIntegrationController extends Controller
{
    public function __construct(
        protected SparcIntegrationService $sparcService
    ) {}

    /**
     * Health check and handshake endpoint for SPARC.
     */
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'app' => 'HaloAPU',
            'version' => app()->version(),
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * List eligible Humas tickets (Reels & Feed/Meme) with optional delta filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Ticket::with([
            'user.divisi',
            'user.orgUnit',
            'createdByAdmin',
            'assignedAdmin',
            'subUnit.unit',
            'subUnit.formFields',
            'attachments',
            'logs.admin',
            'slaTracking',
        ]);

        if ($request->filled('updated_since')) {
            try {
                $since = Carbon::parse($request->query('updated_since'));
                $query->where('updated_at', '>=', $since);
            } catch (\Throwable) {
                // Ignore invalid date string
            }
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $cleanId = str_replace('-', '', $search);
            $query->where(function ($q) use ($search, $cleanId) {
                $q->where('id', 'like', "%{$cleanId}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%");
                    });
            });
        }

        $allTickets = $query->orderByDesc('updated_at')->get();

        // Filter in memory for exact sub_unit and dynamic form field criteria
        $filtered = $allTickets->filter(fn (Ticket $t) => $this->sparcService->matchesSparcFilter($t) !== null);

        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $total = $filtered->count();

        $pagedTickets = $filtered->slice(($page - 1) * $perPage, $perPage);
        $mapped = $pagedTickets->map(fn (Ticket $t) => $this->sparcService->serializeTicketForSparc($t))->values();

        return response()->json([
            'data' => $mapped,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'synced_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Show single eligible ticket.
     */
    public function show(string $id): JsonResponse
    {
        $cleanId = str_replace('-', '', $id);
        /** @var Ticket|null $ticket */
        $ticket = Ticket::with([
            'user.divisi',
            'user.orgUnit',
            'createdByAdmin',
            'assignedAdmin',
            'subUnit.unit',
            'subUnit.formFields',
            'attachments',
            'logs.admin',
            'slaTracking',
        ])
            ->where('id', $cleanId)
            ->orWhere('id', $id)
            ->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        if (! $this->sparcService->matchesSparcFilter($ticket)) {
            return response()->json(['message' => 'Tiket tidak berada dalam cakupan integrasi SPARC Humas.'], 404);
        }

        return response()->json([
            'data' => $this->sparcService->serializeTicketForSparc($ticket),
        ]);
    }

    /**
     * Transition ticket status from SPARC (e.g. on_proses, pending, solve, reject).
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $cleanId = str_replace('-', '', $id);
        /** @var Ticket|null $ticket */
        $ticket = Ticket::where('id', $cleanId)->orWhere('id', $id)->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:on_proses,pending,solve,reject'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'deliverable_url' => ['nullable', 'url', 'max:500'],
            'actor_name' => ['nullable', 'string', 'max:100'],
            'actor_email' => ['nullable', 'email', 'max:100'],
        ]);

        $actor = $this->sparcService->resolveActingAdmin(
            $validated['actor_email'] ?? null,
            $validated['actor_name'] ?? 'SPARC System'
        );

        try {
            TicketStatusService::applyTransition(
                $ticket,
                $validated['status'],
                $validated['catatan'] ?? null,
                $actor,
                [],
                $validated['deliverable_url'] ?? null,
                skipSparcLoop: true
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Status tiket berhasil diperbarui.',
            'data' => $this->sparcService->serializeTicketForSparc($ticket->fresh()),
        ]);
    }

    /**
     * Send a comment / reply from SPARC to the HaloAPU ticket requester.
     */
    public function reply(Request $request, string $id): JsonResponse
    {
        $cleanId = str_replace('-', '', $id);
        /** @var Ticket|null $ticket */
        $ticket = Ticket::where('id', $cleanId)->orWhere('id', $id)->first();

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'catatan' => ['required', 'string', 'max:1000'],
            'actor_name' => ['nullable', 'string', 'max:100'],
            'actor_email' => ['nullable', 'email', 'max:100'],
        ]);

        $actor = $this->sparcService->resolveActingAdmin(
            $validated['actor_email'] ?? null,
            $validated['actor_name'] ?? 'Humas SPARC'
        );

        $log = TicketLog::create([
            'ticket_id' => $ticket->id,
            'admin_id' => $actor?->id,
            'aksi' => 'balasan',
            'catatan' => $validated['catatan'],
        ]);

        try {
            TicketChatBridgeService::syncTicketReplyToChat($ticket, $log);
        } catch (\Throwable) {
            // Chat bridge is optional/best-effort
        }

        return response()->json([
            'message' => 'Balasan berhasil dikirimkan ke tiket HaloAPU.',
        ]);
    }

    /**
     * List Humas unit admin accounts so SPARC can map/assign operators without exposing secrets.
     */
    public function humasAccounts(Request $request): JsonResponse
    {
        $query = Admin::query()
            ->with('roles')
            ->whereHas('units', function ($q): void {
                $q->whereRaw('LOWER(nama_unit) = ?', ['humas']);
            })
            ->orderBy('name')
            ->orderBy('username');

        if ($request->boolean('active_only') && Schema::hasColumn('admins', 'is_active')) {
            $query->where('is_active', true);
        }

        $accounts = $query->get()
            ->filter(fn (Admin $admin): bool => ! $request->boolean('active_only') || $this->isAdminActive($admin))
            ->map(function (Admin $admin): array {
                $path = $admin->avatar_path ?? ($admin->avatar ?? null);
                $avatarUrl = $path ? url('api/attachments/serve?path='.$path) : null;
                $roleName = $admin->getRoleNames()->first() ?? 'Admin';

                return [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'username' => (string) $admin->username,
                    'email' => (string) $admin->email,
                    'no_wa' => $admin->no_wa ? (string) $admin->no_wa : null,
                    'role' => (string) $roleName,
                    'is_active' => $this->isAdminActive($admin),
                    'avatar_url' => $avatarUrl,
                ];
            })
            ->values();

        return response()->json([
            'data' => $accounts,
            'total' => $accounts->count(),
        ]);
    }

    /**
     * Send an in-app database reminder notification to Humas admins and the ticket's assigned operator.
     */
    public function publishReminder(Request $request, string $id): JsonResponse
    {
        $ticket = $this->findTicketById($id, ['assignedAdmin', 'subUnit.unit']);

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:1000'],
            'content_id' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:255'],
            'sparc_url' => ['nullable', 'string', 'url:http,https', 'max:500'],
        ]);

        $humasQuery = Admin::query()
            ->whereHas('units', function ($q): void {
                $q->whereRaw('LOWER(nama_unit) = ?', ['humas']);
            });

        if (Schema::hasColumn('admins', 'is_active')) {
            $humasQuery->where('is_active', true);
        }

        $recipients = $humasQuery->get();

        if ($ticket->assignedAdmin instanceof Admin) {
            $recipients->push($ticket->assignedAdmin);
        }

        $recipients = $recipients
            ->filter(fn (Admin $admin): bool => $this->isAdminActive($admin))
            ->unique('id')
            ->values();

        if ($recipients->isNotEmpty()) {
            $notification = new SparcPublishLinkReminderNotification(
                ticket: $ticket,
                customMessage: $validated['message'] ?? null,
                contentId: $validated['content_id'] ?? null,
                contentTitle: $validated['title'] ?? null,
                sparcUrl: $validated['sparc_url'] ?? null,
            );

            Notification::send($recipients, $notification);

            foreach ($recipients as $recipient) {
                Cache::forget('unread_notif_'.Admin::class."_{$recipient->id}");
            }
        }

        return response()->json([
            'message' => $recipients->isEmpty()
                ? 'Tidak ada admin Humas aktif yang ditemukan untuk menerima pengingat.'
                : 'Pengingat link publikasi berhasil dikirimkan.',
            'notified_count' => $recipients->count(),
        ]);
    }

    /**
     * Update a ticket's deliverable URL and record a timeline entry even if the ticket is already solved.
     */
    public function updateDeliverable(Request $request, string $id): JsonResponse
    {
        $ticket = $this->findTicketById($id);

        if (! $ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'deliverable_url' => ['required', 'string', 'url:http,https', 'max:500'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'actor_name' => ['nullable', 'string', 'max:100'],
            'actor_email' => ['nullable', 'email', 'max:100'],
        ]);

        $actor = $this->sparcService->resolveActingAdmin(
            $validated['actor_email'] ?? null,
            $validated['actor_name'] ?? 'Humas SPARC'
        );

        $ticket->deliverable_url = $validated['deliverable_url'];
        $ticket->save();

        $noteParts = [];
        if (! empty($validated['catatan'])) {
            $noteParts[] = trim((string) $validated['catatan']);
        }
        $noteParts[] = 'Hasil: '.$validated['deliverable_url'];

        $log = TicketLog::create([
            'ticket_id' => $ticket->id,
            'admin_id' => $actor?->id,
            'aksi' => 'deliverable',
            'catatan' => implode(' | ', $noteParts),
            'timestamp' => now(),
        ]);

        try {
            TicketChatBridgeService::syncTicketReplyToChat($ticket, $log);
        } catch (\Throwable) {
            // Chat bridge is optional/best-effort
        }

        return response()->json([
            'message' => 'Link deliverable tiket berhasil diperbarui.',
            'data' => $this->sparcService->serializeTicketForSparc($ticket->fresh()),
        ]);
    }

    /**
     * Find a ticket by normalized or raw identifier.
     *
     * @param  array<int, string>  $with
     */
    private function findTicketById(string $id, array $with = []): ?Ticket
    {
        $cleanId = str_replace('-', '', $id);
        $query = Ticket::query();

        if ($with !== []) {
            $query->with($with);
        }

        /** @var Ticket|null $ticket */
        $ticket = $query->where('id', $cleanId)->orWhere('id', $id)->first();

        return $ticket;
    }

    /**
     * Determine whether an admin account should be treated as active.
     */
    private function isAdminActive(Admin $admin): bool
    {
        $attributes = $admin->getAttributes();

        return array_key_exists('is_active', $attributes)
            ? (bool) $attributes['is_active']
            : true;
    }

    /**
     * Securely proxy attachment binary file to SPARC without requiring public S3 / web access.
     */
    public function streamAttachment(int|string $attachmentId): StreamedResponse|JsonResponse
    {
        /** @var TicketAttachment|null $attachment */
        $attachment = TicketAttachment::with('ticket')->find($attachmentId);

        if (! $attachment) {
            return response()->json(['message' => 'Lampiran tidak ditemukan.'], 404);
        }

        if (! $this->sparcService->matchesSparcFilter($attachment->ticket)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $resolved = DocumentContentService::findAttachmentDiskAndPath((string) $attachment->file_path);
        if ($resolved === null) {
            return response()->json(['message' => 'File fisik tidak ditemukan pada storage.'], 404);
        }

        $safeName = DocumentContentService::sanitizeDownloadFilename(
            (string) $attachment->original_name,
            $resolved['path'],
        );

        return $resolved['disk']->response(
            $resolved['path'],
            $safeName,
            [
                'Content-Disposition' => 'inline; filename="'.$safeName.'"',
                'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
}
