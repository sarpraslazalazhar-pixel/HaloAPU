<?php

use App\Http\Middleware\EnsureAdminCleaningAccess;
use App\Http\Middleware\EnsureUserAccountActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifySparcIntegrationToken;
use Illuminate\Foundation\Application;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\StartSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        // Security headers applied globally to all responses
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            EnsureUserAccountActive::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            return route('login');
        });

        $middleware->redirectUsersTo(function (Request $request) {
            if ($request->is('admin') || $request->is('admin/*')) {
                return route('admin.dashboard');
            }

            return route('dashboard');
        });

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'sparc.token' => VerifySparcIntegrationToken::class,
            'cleaning.admin' => EnsureAdminCleaningAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $rawPostMax = ini_get('post_max_size');
            $postMax = trim((string) ($rawPostMax !== false && $rawPostMax !== '' ? $rawPostMax : '8M'));
            $message = "Total ukuran berkas melebihi batas unggahan server (post_max_size = {$postMax}). Kurangi ukuran atau jumlah lampiran, atau naikkan batas post_max_size di server.";

            if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return response()->json([
                    'error' => $message,
                    'message' => $message,
                ], 413);
            }

            $buildRedirect = static fn () => redirect()->back()
                ->withErrors([
                    'attachment' => $message,
                    'general_attachments' => $message,
                ])
                ->with('error', $message);

            if ($request->hasSession()) {
                return $buildRedirect();
            }

            return (new Pipeline(app()))
                ->send($request)
                ->through([
                    EncryptCookies::class,
                    AddQueuedCookiesToResponse::class,
                    StartSession::class,
                ])
                ->then($buildRedirect);
        });
    })->create();
