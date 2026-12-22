<?php

use App\Http\Controllers\Admin\ExternalPublicationApiController;
use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CleaningController;
use App\Http\Controllers\Api\CsatApiController;
use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\MonitorApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SparcIntegrationController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Middleware\EnsureUserAccountActive;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:api-login');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/contact-admin', [AuthController::class, 'contactAdmin'])->middleware('throttle:10,1');
Route::get('/app-version', [AppVersionController::class, 'show'])->middleware('throttle:60,1');
Route::post('/internal/app-releases', [AppVersionController::class, 'storeInternal'])->middleware('throttle:20,1');

Route::middleware(['auth:sanctum', EnsureUserAccountActive::class.':api'])->group(function () {
    // Proxy to serve attachments with CORS headers for Flutter Web
    Route::get('/attachments/serve', [TicketController::class, 'serveAttachment']);

    // Auth & Profile
    Route::get('/user', [AuthController::class, 'profile']);
    Route::put('/user', [AuthController::class, 'updateProfile']);
    Route::post('/user/deactivate', [AuthController::class, 'deactivateAccount']);
    Route::post('/user/avatar', [AuthController::class, 'uploadAvatar']);
    Route::post('/user/change-password', [AuthController::class, 'changePassword']);
    Route::post('/fcm-token', [AuthController::class, 'storeFcmToken']);
    Route::post('/users/fcm-token', [AuthController::class, 'storeFcmToken']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Chat / Inbox — shares tables with the web chat, so both stay in sync.
    Route::get('/conversations', [ChatController::class, 'index']);
    Route::get('/conversations/{conversation}', [ChatController::class, 'show']);
    Route::post('/conversations/{conversation}/messages', [ChatController::class, 'store']);
    Route::put('/chat/messages/{message}', [ChatController::class, 'update']);
    Route::post('/conversations/{conversation}/read', [ChatController::class, 'read']);
    Route::get('/tickets/{ticket}/chat', [ChatController::class, 'ticketRoom']);
    Route::get('/chat/attachments/{attachment}', [ChatController::class, 'downloadAttachment']);

    // WebSocket channel auth for Bearer tokens (Flutter). The web route
    // /broadcasting/auth is session-only, so mobile needs its own entrypoint.
    Route::post('/broadcasting/auth', [BroadcastController::class, 'authenticate']);

    // Dashboard
    Route::get('/dashboard', [DashboardApiController::class, 'index']);

    // Monitor (Pantauan Langsung)
    Route::get('/monitor/assets', [MonitorApiController::class, 'assets']);
    Route::get('/monitor/calendar', [MonitorApiController::class, 'calendar']);

    // Services
    Route::get('/services', [ServiceController::class, 'index']);
    Route::get('/services/{subUnitId}/fields', [ServiceController::class, 'fields']);

    // Tickets
    Route::get('/tickets', [TicketController::class, 'index']);
    Route::get('/tickets/loan-recipients', [TicketController::class, 'loanRecipientOptions']);
    Route::get('/tickets/{id}', [TicketController::class, 'show']);
    Route::post('/tickets', [TicketController::class, 'store']);
    Route::post('/tickets/{id}/reply', [TicketController::class, 'reply']);
    Route::patch('/tickets/{id}/reply/{logId}', [TicketController::class, 'updateReply']);
    Route::post('/tickets/{id}/assign', [TicketController::class, 'assignOperator']);
    Route::patch('/tickets/{id}/cancel', [TicketController::class, 'cancel']);
    Route::patch('/tickets/{id}/cancel-booking', [TicketController::class, 'cancelBooking']);
    Route::post('/tickets/{id}/accept', [TicketController::class, 'acceptResult']);
    Route::post('/tickets/{id}/revision', [TicketController::class, 'requestRevision']);
    Route::post('/tickets/{id}/status', [TicketController::class, 'changeStatus']);
    Route::post('/tickets/{id}/enqueue', [TicketController::class, 'enqueuePending']);
    Route::post('/tickets/{id}/activate-from-queue', [TicketController::class, 'activateFromQueue']);
    Route::post('/tickets/{id}/resume-work', [TicketController::class, 'resumeWork']);
    Route::post('/tickets/{id}/serahkan-alat', [TicketController::class, 'serahkanAlat']);
    Route::post('/tickets/{id}/lapor-kembali-alat', [TicketController::class, 'laporKembaliAlat']);
    Route::post('/tickets/{id}/kembalikan-alat', [TicketController::class, 'kembalikanAlat']);
    Route::post('/tickets/{id}/finish-booking', [TicketController::class, 'finishBookingEarly']);
    Route::post('/tickets/{id}/confirm-booking', [TicketController::class, 'confirmBooking']);
    Route::patch('/tickets/{id}/priority', [TicketController::class, 'changePriority']);
    Route::patch('/tickets/{id}/form', [TicketController::class, 'updateForm']);

    // CSAT / Ratings
    Route::post('/tickets/{id}/rate', [CsatApiController::class, 'store']);
    Route::get('/ratings/pending', [CsatApiController::class, 'pending']);
    Route::get('/ratings', [CsatApiController::class, 'index']);

    // Notifications
    Route::get('/notifications', [NotificationApiController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationApiController::class, 'unreadCount']);
    Route::patch('/notifications/{id}/read', [NotificationApiController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationApiController::class, 'markAllAsRead']);
    Route::delete('/notifications/{id}', [NotificationApiController::class, 'destroy']);

    // Admin Device & User Management
    Route::get('/admin/users', [AuthController::class, 'getAdminUsersList']);
    Route::patch('/admin/users/{user}/status', [AuthController::class, 'updateUserStatus']);
    Route::post('/admin/users/{id}/reset-device', [AuthController::class, 'resetUserDevice']);
    Route::post('/admin/admins/{id}/reset-device', [AuthController::class, 'resetAdminDevice']);
    Route::get('/admin/settings/device-lock', [AuthController::class, 'getDeviceLockSetting']);
    Route::post('/admin/settings/device-lock', [AuthController::class, 'toggleDeviceLockSetting']);

    // External Publications & Author KPI
    Route::prefix('external-publications')->group(function () {
        Route::get('/', [ExternalPublicationApiController::class, 'index']);
        Route::get('/kpi', [ExternalPublicationApiController::class, 'kpi']);
        Route::get('/live', [ExternalPublicationApiController::class, 'live']);
        Route::post('/sync', [ExternalPublicationApiController::class, 'sync']);
        Route::post('/items', [ExternalPublicationApiController::class, 'storeItem']);
        Route::delete('/items/{externalPublication}', [ExternalPublicationApiController::class, 'destroyItem'])->whereNumber('externalPublication');
        Route::get('/aliases', [ExternalPublicationApiController::class, 'aliasesIndex']);
        Route::post('/aliases', [ExternalPublicationApiController::class, 'storeAlias']);
        Route::delete('/aliases/{alias}', [ExternalPublicationApiController::class, 'destroyAlias']);
    });
});

// =====================================================================
// Jadwal & Monitoring Kebersihan OB (khusus akun Admin; guest/User => 403)
// =====================================================================
Route::prefix('admin/cleaning')
    ->middleware(['cleaning.admin', EnsureUserAccountActive::class.':api'])
    ->group(function () {
        Route::post('/scan', [CleaningController::class, 'scan'])->middleware('throttle:60,1');
        Route::post('/submit', [CleaningController::class, 'submit'])->middleware('throttle:30,1');
        Route::get('/my-today', [CleaningController::class, 'myToday']);
        Route::get('/monitor', [CleaningController::class, 'monitor']);
        Route::get('/attachments/{id}', [CleaningController::class, 'streamAttachment'])->whereNumber('id');
    });

// =====================================================================
// SPARC v3 Server-to-Server Integration API
// =====================================================================
Route::prefix('integrations/sparc')
    ->middleware('sparc.token')
    ->group(function () {
        Route::get('ping', [SparcIntegrationController::class, 'ping']);
        Route::get('humas-accounts', [SparcIntegrationController::class, 'humasAccounts']);
        Route::get('tickets', [SparcIntegrationController::class, 'index']);
        Route::get('tickets/{id}', [SparcIntegrationController::class, 'show']);
        Route::post('tickets/{id}/status', [SparcIntegrationController::class, 'updateStatus']);
        Route::post('tickets/{id}/reply', [SparcIntegrationController::class, 'reply']);
        Route::post('tickets/{id}/publish-reminder', [SparcIntegrationController::class, 'publishReminder']);
        Route::post('tickets/{id}/deliverable', [SparcIntegrationController::class, 'updateDeliverable']);
        Route::get('attachments/{attachment}', [SparcIntegrationController::class, 'streamAttachment'])->name('sparc.attachments.stream');
    });
