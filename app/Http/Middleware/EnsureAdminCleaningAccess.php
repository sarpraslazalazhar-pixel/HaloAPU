<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang endpoint /api/admin/cleaning/*: hanya akun `Admin` ber-token Sanctum yang valid.
 * Tamu, token tidak valid, dan akun `User` biasa selalu mendapat 403.
 */
class EnsureAdminCleaningAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('sanctum')->user();

        if (! $user instanceof Admin) {
            return response()->json([
                'message' => 'Akses ditolak.',
                'error_code' => 'FORBIDDEN',
            ], 403);
        }

        auth()->shouldUse('sanctum');
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
