<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\User;
use App\Services\AccountDeviceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** Menolak sesi yang diterbitkan sebelum akun dinonaktifkan atau sandi diubah. */
class EnsureUserAccountActive
{
    public function handle(Request $request, Closure $next, string $mode = 'web'): Response
    {
        if ($mode === 'api') {
            $user = $request->user();

            if ($user instanceof User && ! $user->is_active) {
                $user->currentAccessToken()?->delete();

                return response()->json([
                    'message' => 'Akun tidak aktif. Hubungi admin untuk mengaktifkannya kembali.',
                    'error_code' => 'ACCOUNT_INACTIVE',
                ], 401);
            }

            $token = $user?->currentAccessToken();
            if ($token instanceof PersonalAccessToken && $token->name === 'mobile-app-token'
                && $token->account_device_id === null && AccountDeviceService::lockApplies($user)) {
                $token->delete();

                return response()->json([
                    'message' => 'Sesi perangkat telah berakhir. Silakan masuk kembali.',
                    'error_code' => 'DEVICE_REQUIRED',
                ], 401);
            }

            return $next($request);
        }

        $adminGuard = Auth::guard('admin');
        $admin = $adminGuard->user();
        if ($admin instanceof Admin && ! $this->hasCurrentVersion($request, 'admin_session_version', (int) $admin->session_version)) {
            $adminGuard->logoutCurrentDevice();
            $request->session()->forget('admin_session_version');

            if ($request->is('admin', 'admin/*')) {
                return $this->reject($request, false);
            }
        }

        $guard = Auth::guard('web');
        $user = $guard->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->is_active && $this->hasCurrentVersion($request, 'user_session_version', (int) $user->session_version)) {
            return $next($request);
        }

        $guard->logoutCurrentDevice();
        $request->session()->forget('user_session_version');

        // An admin session on the same browser must survive a stale web guard.
        if (Auth::guard('admin')->check() && $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        return $this->reject($request, ! $user->is_active);
    }

    private function hasCurrentVersion(Request $request, string $key, int $version): bool
    {
        $session = $request->session();
        if (! $session->has($key) && $version === 0) {
            $session->put($key, $version);
        }

        return (int) $session->get($key, -1) === $version;
    }

    private function reject(Request $request, bool $inactive): Response
    {
        if ($request->expectsJson() || $request->is('broadcasting/*') || $request->is('push/*')) {
            return response()->json([
                'message' => $inactive
                    ? 'Akun tidak aktif. Hubungi admin untuk mengaktifkannya kembali.'
                    : 'Sesi Anda telah berakhir. Silakan masuk kembali.',
                'error_code' => $inactive ? 'ACCOUNT_INACTIVE' : 'SESSION_EXPIRED',
            ], 401);
        }

        return redirect()->route('login');
    }
}
