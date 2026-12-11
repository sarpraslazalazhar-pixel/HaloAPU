<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Csat;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CsatApiController extends Controller
{
    /**
     * Submit a CSAT rating for a ticket.
     */
    public function store(Request $request, string $id)
    {
        $user = $request->user();

        $ticket = Ticket::with('subUnit')
            ->where('id', str_replace('-', '', $id))
            ->orWhere('id', $id)
            ->first();

        if (!$ticket) {
            return response()->json(['message' => 'Tiket tidak ditemukan'], 404);
        }

        $isAdmin = $user instanceof \App\Models\Admin;
        $isOwner = $isAdmin
            ? $ticket->isSubmittedBy($user)
            : $ticket->isOwnedByUser($user);

        if (! $isOwner) {
            return response()->json(['message' => 'Akses ditolak'], 403);
        }

        if (! in_array(strtolower($ticket->status), ['solve', 'selesai'])) {
            return response()->json([
                'message' => 'Rating hanya bisa diberikan untuk tiket yang sudah diselesaikan',
            ], 422);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'komentar' => 'nullable|string|max:1000',
        ]);

        $csat = Csat::updateOrCreate(
            ['ticket_id' => $ticket->id],
            [
                'user_id' => $isAdmin ? $ticket->user_id : $user->id,
                'admin_id' => $isAdmin ? $user->id : null,
                'rating' => $validated['rating'],
                'komentar' => $validated['komentar'] ?? null,
            ]
        );
        // Update ticket status to 'Selesai' after rating
        if ($ticket->status !== 'Selesai' && Ticket::whereKey($ticket->id)
            ->whereIn('status', ['solve', 'selesai', 'Selesai'])
            ->update(['status' => 'Selesai'])) {
            $ticket->status = 'Selesai';
        }

        // Notify admins
        try {
            $notifiedAdmins = \App\Models\Admin::whereHas('units', function ($query) use ($ticket) {
                $query->where('units.id', $ticket->subUnit?->unit_id);
            })->orWhereHas('roles', function ($q) {
                $q->whereIn('name', ['superadmin', 'Super Admin']);
            })->get();

            if ($isAdmin) {
                $notifiedAdmins = $notifiedAdmins->where('id', '!=', $user->id)->values();
            }

            if ($notifiedAdmins->isNotEmpty() && class_exists(\App\Notifications\TicketRatedAdminNotification::class)) {
                \Illuminate\Support\Facades\Notification::send($notifiedAdmins, new \App\Notifications\TicketRatedAdminNotification($ticket, $validated['rating'], $validated['komentar'] ?? ''));
            }
        } catch (\Exception $e) {
            // Silently ignore notification errors
        }

        return response()->json([
            'data' => [
                'id' => $csat->id,
                'ticketId' => $ticket->formatted_id ?? (string) $ticket->id,
                'rating' => $csat->rating,
                'comment' => $csat->komentar,
                'createdAt' => $csat->created_at->toIso8601String(),
            ],
            'message' => 'Terima kasih atas rating kamu!',
        ], 201);
    }

    /**
     * Get user's CSAT rating history.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Csat::query();
        if ($user instanceof \App\Models\Admin) {
            $scope = $request->query('scope', $request->query('tab', 'incoming'));
            if (in_array($scope, ['submitted', 'saya_ajukan', 'mine'], true)) {
                $query->where(function ($q) use ($user) {
                    $q->where('admin_id', $user->id)
                        ->orWhereHas('ticket', function ($tq) use ($user) {
                            $tq->submittedBy($user);
                        });
                });
            } else {
                $query->whereHas('ticket', function ($tq) use ($user) {
                    $tq->accessibleBy($user);
                });
            }
        } else {
            $query->where('user_id', $user->id);
        }

        $csats = $query->with(['ticket' => function ($q) {
                $q->select('id', 'status', 'sub_unit_id', 'form_data', 'created_at')
                    ->with('subUnit:id,nama_layanan');
            }])
            ->latest()
            ->paginate($request->get('per_page', 10));

        $formattedCsats = $csats->getCollection()->map(function ($csat) {
            return [
                'id' => (string) $csat->id,
                'ticketId' => $csat->ticket ? ($csat->ticket->formatted_id ?? (string) $csat->ticket->id) : '',
                'ticketTitle' => $csat->ticket ? $csat->ticket->judul : '',
                'category' => $csat->ticket && $csat->ticket->subUnit ? $csat->ticket->subUnit->nama_layanan : '',
                'score' => (int) $csat->rating,
                'comment' => $csat->komentar,
                'createdAt' => $csat->created_at->toIso8601String(),
            ];
        });

        return response()->json([
            'data' => $formattedCsats,
            'meta' => [
                'current_page' => $csats->currentPage(),
                'last_page' => $csats->lastPage(),
                'per_page' => $csats->perPage(),
                'total' => $csats->total(),
            ],
        ], 200);
    }

    /**
     * Get tickets that need CSAT rating (pending).
     */
    public function pending(Request $request)
    {
        $user = $request->user();

        if ($user instanceof \App\Models\Admin) {
            $pendingTickets = Ticket::submittedBy($user)
                ->whereIn(DB::raw('LOWER(status)'), ['solve', 'selesai'])
                ->whereDoesntHave('csat')
                ->with('subUnit:id,nama_layanan')
                ->latest()
                ->get();
        } else {
            $matchedAdminIds = Ticket::matchedAdminIdsForUser($user);
            $pendingTickets = Ticket::where(function ($q) use ($user, $matchedAdminIds) {
                $q->where('user_id', $user->id);
                if (! empty($matchedAdminIds)) {
                    $q->orWhereIn('created_by_admin_id', $matchedAdminIds);
                }
            })
                ->whereIn(DB::raw('LOWER(status)'), ['solve', 'selesai'])
                ->whereDoesntHave('csat')
                ->with('subUnit:id,nama_layanan')
                ->latest()
                ->get();
        }

        $formatted = $pendingTickets->map(function ($ticket) {
            return [
                'id' => (string) $ticket->id,
                'ticketId' => $ticket->formatted_id ?? (string) $ticket->id,
                'ticketTitle' => $ticket->judul,
                'category' => $ticket->subUnit ? $ticket->subUnit->nama_layanan : '',
                'completedAt' => $ticket->updated_at->toIso8601String(),
            ];
        });

        return response()->json([
            'data' => $formatted,
        ], 200);
    }
}
