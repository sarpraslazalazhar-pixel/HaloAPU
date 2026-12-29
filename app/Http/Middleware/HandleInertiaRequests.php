<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\Admin;
use App\Models\User;
use App\Models\WebUpdate;
use App\Services\TicketWorkQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $webUser = $request->user('web');
        if ($webUser && (!$webUser->last_seen_at || $webUser->last_seen_at->lt(now()->subMinutes(2)))) {
            $webUser->updateQuietly(['last_seen_at' => now()]);
        }

        $adminUser = $request->user('admin');
        if ($adminUser && (!$adminUser->last_seen_at || $adminUser->last_seen_at->lt(now()->subMinutes(2)))) {
            $adminUser->updateQuietly(['last_seen_at' => now()]);
        }

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $webUser,
                'admin' => $adminUser,
                'remembered' => [
                    'web' => $webUser !== null && (($request->hasSession() && (bool) $request->session()->get('auth.remember.web', false)) || Auth::guard('web')->viaRemember()),
                    'admin' => $adminUser !== null && (($request->hasSession() && (bool) $request->session()->get('auth.remember.admin', false)) || Auth::guard('admin')->viaRemember()),
                ],
                'is_super_admin' => fn () => $adminUser ? $adminUser->hasRole(['superadmin', 'Super Admin']) : false,
                'roles' => fn () => $adminUser ? $adminUser->getRoleNames()->values()->all() : [],
                'can_checklist_cleaning' => fn () => $adminUser ? $adminUser->canChecklistCleaning() : false,
                'can_assess_ticket_workload' => fn () => $adminUser ? $adminUser->can('assess-ticket-workload') : false,
                'permissions' => fn () => $adminUser
                    ? Cache::remember(
                        "admin_perms_{$adminUser->id}",
                        300,
                        fn () => $adminUser->hasRole(['superadmin', 'Super Admin'])
                            ? \Spatie\Permission\Models\Permission::pluck('name')->toArray()
                            : $adminUser->getAllPermissions()->pluck('name')->toArray()
                    )
                    : [],
            ],
            'activeAssignedTicket' => fn () => $adminUser && $request->is('admin/*')
                ? TicketWorkQueue::payload((int) $adminUser->id)
                : null,
            'flash' => [
                'message' => fn () => $request->session()->get('message'),
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'role_selection_required' => fn () => $request->session()->get('role_selection_required'),
                'available_roles' => fn () => $request->session()->get('available_roles'),
            ],
            'appConfig' => fn () => \App\Models\SystemConfig::getAppConfig(),
            'unread_chat_count' => fn () => $this->getUnreadChatCount($request),
            'webUpdateSummary' => fn () => $this->getWebUpdateSummary($request),
        ]);
    }

    /**
     * @return array{total_count: int, unread_count: int, popup_update: array<string, mixed>|null}|null
     */
    protected function getWebUpdateSummary(Request $request): ?array
    {
        if ($request->is('admin*')) {
            $admin = $request->user('admin');

            return $admin instanceof Admin
                ? WebUpdate::summaryForReader('admin', (int) $admin->id)
                : null;
        }

        $user = $request->user('web');

        return $user instanceof User
            ? WebUpdate::summaryForReader('user', (int) $user->id)
            : null;
    }

    protected function getUnreadChatCount(Request $request): int
    {
        if ($request->is('admin*')) {
            $admin = $request->user('admin') ?? $request->user('web');
            if ($admin instanceof Admin) {
                return (int) \Illuminate\Support\Facades\Cache::remember(
                    "unread_chat_admin_{$admin->id}",
                    60,
                    fn () => $this->calculateUnreadChatCountForAdmin($admin)
                );
            }
        } else {
            $user = $request->user('web') ?? $request->user('admin');
            if ($user instanceof User) {
                return (int) \Illuminate\Support\Facades\Cache::remember(
                    "unread_chat_user_{$user->id}",
                    60,
                    fn () => $this->calculateUnreadChatCountForUser($user)
                );
            }
        }

        return 0;
    }

    protected function calculateUnreadChatCountForAdmin(Admin $admin): int
    {
        return \App\Models\Message::whereHas('conversation', function ($q) use ($admin) {
            $q->where('type', 'ticket')
              ->whereHas('ticket', fn ($tq) => $tq->accessibleBy($admin));
        })
        ->where(function ($sq) use ($admin) {
            $sq->where('sender_type', '!=', \App\Models\Admin::class)
               ->orWhere('sender_id', '!=', $admin->id);
        })
        ->whereDoesntHave('reads', function ($rq) use ($admin) {
            $rq->where('user_type', \App\Models\Admin::class)->where('user_id', $admin->id);
        })
        ->count();
    }

    protected function calculateUnreadChatCountForUser(User $user): int
    {
        return \App\Models\Message::whereHas('conversation', function ($q) use ($user) {
            $q->where('type', 'ticket')->whereHas('ticket', fn ($t) => $t->ownedByUser($user));
        })
        ->where(function ($sq) use ($user) {
            $sq->where('sender_type', '!=', \App\Models\User::class)
               ->orWhere('sender_id', '!=', $user->id);
        })
        ->whereDoesntHave('reads', function ($rq) use ($user) {
            $rq->where('user_type', \App\Models\User::class)->where('user_id', $user->id);
        })
        ->count();
    }
}
