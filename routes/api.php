<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\AdminAgentController;
use App\Http\Controllers\AdminClientController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\StatisticsChatbotController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\BugsController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\NotificationController;
use App\Http\Middleware\BlockWhileImpersonating;
use Illuminate\Support\Facades\Auth;



Route::prefix('auth')->group(function () {
    // El registro envía un correo: se limita para que no se use para molestar a terceros.
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/social', [SocialAuthController::class, 'providers']);
    Route::post('/social/{provider}', [SocialAuthController::class, 'login'])->middleware('throttle:20,1');
    Route::post('/verify-email', [EmailVerificationController::class, 'verify'])->middleware('throttle:20,1');
    Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/verify-email/resend', [EmailVerificationController::class, 'resend']);
        Route::post('/impersonation/stop', [ImpersonationController::class, 'stop']);
    });
});

//admin services
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/services', [ServiceController::class, 'index'])->middleware('permission:view services');
    Route::get('/services/{id}', [ServiceController::class, 'show']);
    Route::post('/services', [ServiceController::class, 'store'])->middleware('permission:create services');
    Route::put('/services/update/{id}', [ServiceController::class, 'update'])->middleware('permission:update services');
    Route::delete('/services/{id}', [ServiceController::class, 'destroy'])->middleware('permission:delete services');
    
});


// formulario de contacto del sitio kaica.co (máximo 5 envíos por minuto por IP)
Route::post('/contact', [ContactController::class, 'send'])->middleware('throttle:5,1');

Route::get('/agents', [ServiceController::class, 'listActiveServices']);
Route::get('/agents/{slug}', [ServiceController::class, 'agentBySlug']);

//user chatbot
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/chatbot', [ChatbotController::class, 'index']);
    Route::post('/chatbot', [ChatbotController::class, 'store']);
    Route::get('/chatbot/{id}', [ChatbotController::class, 'show']);
    Route::post('/chatbot/update/{public_key}',[ChatbotController::class, 'update'] );
    Route::get('/my-agents', [ChatbotController::class, 'myAgents']);
    Route::post('/my-agents/{public_key}', [ChatbotController::class, 'delete']);
    Route::post('/my-agents/toggle-status/{public_key}', [ChatbotController::class, 'toggleStatus']);
    Route::get('/my-agents/{public_key}',[ChatbotController::class, 'show']);

    // reportes de fallos desde el panel: llegan por correo (máximo 5 por minuto por usuario/IP)
    Route::post('/report-bug', [BugsController::class, 'newReport'])->middleware('throttle:5,1');

});

//user statistics
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/statistics', [StatisticsChatbotController::class, 'dashboardStats']);
    Route::get('/statistics/{public_key}/seven-days', [StatisticsChatbotController::class, 'getSevenDaysStats']);
    Route::get('/statistics/{public_key}/basic-stats', [StatisticsChatbotController::class, 'basicStats']);
    Route::get('/statistics/{public_key}', [StatisticsChatbotController::class, 'chatbotStats']);
    Route::get('/chatbot-conversations/conversations', [ChatController::class, 'getConversations']);
    Route::get('/chatbot-conversations/conversations/{sessionId}/messages', [ChatController::class, 'getSessionMessages']);
    
});

Route::middleware('auth:sanctum')->get('/auth/check', function () {
    return response()->json([
        'authenticated' => true,
        'user' => Auth::user(),
    ]);
});

//user profile
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/profile', [UserController::class, 'index']);
    Route::put('/profile/update-profile', [UserController::class, 'update']);
    Route::post('/profile/update-profile-password', [UserController::class, 'updatePass'])->middleware(BlockWhileImpersonating::class);
    Route::post('/profile/update-profile-notifications', [UserController::class, 'updateNotifications']);
    Route::delete('/profile/update-delete-image-profile', [UserController::class, 'deleteProfileImage']);
});

//campanita del panel
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index']);
    // Un administrador que ve la cuenta de un cliente no debe marcarle los avisos como leídos.
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->middleware(BlockWhileImpersonating::class);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereNumber('id')->middleware(BlockWhileImpersonating::class);
});

//admim routes
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/admin/clients', [ClientsController::class, 'index'])->middleware('permission:ver usuarios');
    Route::get('/admin/statistics', [ClientsController::class, 'statistics'])->middleware('permission:ver usuarios');
    Route::get('/admin/clients/{id}', [ClientsController::class, 'show'])->middleware('permission:ver usuarios');
    Route::post('/admin/clients/{id}/update', [AdminClientController::class, 'update'])->whereNumber('id')->middleware('permission:editar usuarios');
    Route::post('/admin/clients/{id}/delete', [AdminClientController::class, 'destroy'])->whereNumber('id')->middleware('permission:eliminar usuarios');
    Route::post('/admin/clients/{id}/send-verification', [EmailVerificationController::class, 'resendToClient'])->whereNumber('id')->middleware('permission:editar usuarios');
    Route::post('/admin/clients/{id}/send-password-reset', [PasswordResetController::class, 'sendToClient'])->whereNumber('id')->middleware('permission:editar usuarios');
    Route::get('/admin/clients/{id}/notifications', [AdminNotificationController::class, 'index'])->whereNumber('id')->middleware('permission:ver usuarios');
    Route::post('/admin/clients/{id}/notifications', [AdminNotificationController::class, 'send'])->whereNumber('id')->middleware(['permission:editar usuarios', 'throttle:20,1,notify-client']);
    Route::post('/admin/notifications/broadcast', [AdminNotificationController::class, 'broadcast'])->middleware(['role:admin', 'throttle:3,1,notify-all']);
    // Solo el rol admin: ver la cuenta de un cliente es más delicado que editarla.
    Route::post('/admin/clients/{id}/impersonate', [ImpersonationController::class, 'start'])->whereNumber('id')->middleware(['role:admin', 'permission:editar usuarios']);
    Route::get('/admin/agent/statistics/{public_key}/basic-stats', [StatisticsChatbotController::class, 'basicStats'])->middleware('permission:ver usuarios');
    Route::get('/admin/agent/statistics/{public_key}', [StatisticsChatbotController::class, 'chatbotStats'])->middleware('permission:ver usuarios');
    Route::get('/admin/agent/statistics/{public_key}/seven-days', [StatisticsChatbotController::class, 'getSevenDaysStats'])->middleware('permission:ver usuarios');
    Route::get('/admin/agents/{public_key}', [AdminAgentController::class, 'show'])->middleware('permission:ver usuarios');
    Route::get('/admin/agents/{public_key}/errors', [AdminAgentController::class, 'errors'])->middleware('permission:ver usuarios');
    Route::post('/admin/agents/{public_key}/update', [AdminAgentController::class, 'update'])->middleware('permission:editar usuarios');
    Route::post('/admin/agents/{public_key}/status', [AdminAgentController::class, 'toggleStatus'])->middleware('permission:editar usuarios');
    Route::post('/admin/agents/{public_key}/delete', [AdminAgentController::class, 'destroy'])->middleware('permission:eliminar usuarios');
    Route::post('/admin/agents/{public_key}/restore', [AdminAgentController::class, 'restore'])->middleware('permission:editar usuarios');


});