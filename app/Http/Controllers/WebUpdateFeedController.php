<?php

namespace App\Http\Controllers;

use App\Models\WebUpdate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebUpdateFeedController extends Controller
{
    public function adminFeed(Request $request): JsonResponse
    {
        $admin = $request->user('admin');
        if (! $admin) {
            abort(403);
        }

        return response()
            ->json([
                'updates' => WebUpdate::listForReader('admin', (int) $admin->id),
                'summary' => WebUpdate::summaryForReader('admin', (int) $admin->id),
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function adminMarkRead(Request $request): JsonResponse
    {
        $admin = $request->user('admin');
        if (! $admin) {
            abort(403);
        }

        $validated = $request->validate([
            'update_ids' => ['nullable', 'array'],
            'update_ids.*' => ['integer', 'min:1'],
        ]);

        $ids = array_map('intval', $validated['update_ids'] ?? []);
        WebUpdate::markAsReadFor('admin', (int) $admin->id, $ids);

        return response()->json([
            'success' => true,
            'summary' => WebUpdate::summaryForReader('admin', (int) $admin->id),
        ]);
    }

    public function userFeed(Request $request): JsonResponse
    {
        $user = $request->user('web');
        if (! $user) {
            abort(403);
        }

        return response()
            ->json([
                'updates' => WebUpdate::listForReader('user', (int) $user->id),
                'summary' => WebUpdate::summaryForReader('user', (int) $user->id),
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function userMarkRead(Request $request): JsonResponse
    {
        $user = $request->user('web');
        if (! $user) {
            abort(403);
        }

        $validated = $request->validate([
            'update_ids' => ['nullable', 'array'],
            'update_ids.*' => ['integer', 'min:1'],
        ]);

        $ids = array_map('intval', $validated['update_ids'] ?? []);
        WebUpdate::markAsReadFor('user', (int) $user->id, $ids);

        return response()->json([
            'success' => true,
            'summary' => WebUpdate::summaryForReader('user', (int) $user->id),
        ]);
    }
}
