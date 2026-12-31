<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardApiController extends Controller
{
    /**
     * Get dashboard data: ticket stats + recent tickets.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Ticket::query();

        if ($user instanceof \App\Models\Admin) {
            $query->accessibleBy($user);
        } elseif ($user) {
            $query->where('user_id', $user->id);
        }

        // Ringkasan status dihitung per tahun (query `?year=`, default tahun berjalan).
        $currentYear = (int) now()->year;
        $year = (int) $request->input('year');
        $year = ($year >= 2000 && $year <= $currentYear + 1) ? $year : $currentYear;

        $ticketCounts = (clone $query)
            ->whereBetween('created_at', [
                Carbon::create($year)->startOfYear(),
                Carbon::create($year)->endOfYear(),
            ])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->mapWithKeys(fn ($item, $key) => [strtolower($key) => $item]);

        $stats = [
            'menunggu' => (int) ($ticketCounts['open'] ?? 0),
            'diproses' => (int) (($ticketCounts['on_proses'] ?? 0) + ($ticketCounts['assigned'] ?? 0)),
            'selesai' => (int) (($ticketCounts['solve'] ?? 0) + ($ticketCounts['selesai'] ?? 0)),
            'ditolak' => (int) (($ticketCounts['reject'] ?? 0) + ($ticketCounts['dibatalkan'] ?? 0)),
            'aktif' => (int) collect($ticketCounts)->except(['solve', 'selesai', 'reject', 'dibatalkan'])->sum(),
        ];

        // Recent tickets
        $recentTickets = (clone $query)
            ->with(['subUnit:id,nama_layanan', 'user:id,name,username', 'csat'])
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get()
            ->map(function ($ticket) {
                $flutterStatus = match(strtolower($ticket->status)) {
                    'open' => 'open',
                    'assigned', 'on_proses', 'processing' => 'on_proses',
                    'solve', 'selesai', 'solved' => 'solve',
                    'reject', 'rejected' => 'reject',
                    'dibatalkan', 'cancelled' => 'dibatalkan',
                    'need_revision' => 'need_revision',
                    default => 'open'
                };

                return [
                    'id' => $ticket->formatted_id ?? (string) $ticket->id,
                    'title' => $ticket->judul ?? $ticket->title ?? 'Tiket Layanan',
                    'description' => $ticket->deskripsi ?? $ticket->description ?? '',
                    'requesterName' => $ticket->user ? ($ticket->user->name ?? $ticket->user->username) : 'Pengguna',
                    'category' => $ticket->subUnit ? $ticket->subUnit->nama_layanan : 'General',
                    'status' => $flutterStatus,
                    'source' => $ticket->source ?? 'web',
                    'createdAt' => $ticket->created_at ? $ticket->created_at->toIso8601String() : now()->toIso8601String(),
                    'csat' => $ticket->csat ? [
                        'rating' => (int) $ticket->csat->rating,
                        'comment' => $ticket->csat->komentar,
                        'createdAt' => $ticket->csat->created_at?->toIso8601String(),
                    ] : null,
                ];
            });

        // Tiket yang ditugaskan ke admin ini (hanya untuk Admin).
        $assignedToMe = collect();
        if ($user instanceof \App\Models\Admin) {
            $assignedToMe = Ticket::query()
                ->where('assigned_admin_id', $user->id)
                ->whereIn('status', ['open', 'pending', 'on_proses', 'need_revision'])
                ->with(['subUnit:id,nama_layanan', 'user:id,name,username'])
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get()
                ->map(function ($ticket) {
                    $flutterStatus = match(strtolower($ticket->status)) {
                        'open' => 'open',
                        'assigned', 'on_proses', 'processing' => 'on_proses',
                        'solve', 'selesai', 'solved' => 'solve',
                        'reject', 'rejected' => 'reject',
                        'dibatalkan', 'cancelled' => 'dibatalkan',
                        'need_revision' => 'need_revision',
                        'pending' => 'pending',
                        default => 'open'
                    };

                    return [
                        'id' => $ticket->formatted_id ?? (string) $ticket->id,
                        'title' => $ticket->judul ?? $ticket->title ?? 'Tiket Layanan',
                        'description' => $ticket->deskripsi ?? '',
                        'requesterName' => $ticket->user ? ($ticket->user->name ?? $ticket->user->username) : 'Pengguna',
                        'category' => $ticket->subUnit ? $ticket->subUnit->nama_layanan : 'General',
                        'status' => $flutterStatus,
                        'source' => $ticket->source ?? 'web',
                        'createdAt' => $ticket->created_at ? $ticket->created_at->toIso8601String() : now()->toIso8601String(),
                    ];
                });
        }

        return response()->json([
            'data' => [
                'year' => $year,
                'stats' => $stats,
                'recentTickets' => $recentTickets,
                'assignedToMe' => $assignedToMe,
            ],
        ]);
    }
}
