<?php
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SupportController;
use Illuminate\Support\Facades\Route;

// Auth
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/meta', [SupportController::class, 'meta']);
    Route::post('/heartbeat', [AuthController::class, 'heartbeat']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Conversations / tickets
    Route::get('/conversations', [SupportController::class, 'index']);
    Route::post('/conversations', [SupportController::class, 'store'])->middleware('throttle:tickets');
    Route::get('/conversations/{conversation}', [SupportController::class, 'show']);
    Route::get('/conversations/{conversation}/messages', [SupportController::class, 'messages']);
    Route::patch('/conversations/{conversation}', [SupportController::class, 'update']);
    Route::post('/conversations/{conversation}/messages', [SupportController::class, 'sendMessage'])->middleware('throttle:messages');
    Route::post('/conversations/{conversation}/read', [SupportController::class, 'markRead']);
    Route::post('/conversations/{conversation}/typing', [SupportController::class, 'typing'])->middleware('throttle:typing');
    Route::get('/attachments/{attachment}/download', [SupportController::class, 'downloadAttachment']);

    // Staff only
    Route::middleware('staff')->group(function () {
        Route::post('/conversations/{conversation}/claim', [SupportController::class, 'claim']);
        Route::get('/agents', [SupportController::class, 'agents']);
        Route::get('/canned-replies', [SupportController::class, 'cannedReplies']);
        Route::post('/canned-replies', [SupportController::class, 'storeCannedReply']);
        Route::delete('/canned-replies/{cannedReply}', [SupportController::class, 'deleteCannedReply']);
        Route::get('/admin/stats', [AdminController::class, 'stats']);
    });

    // Admin only
    Route::middleware('admin')->group(function () {
        Route::post('/admin/users', [AdminController::class, 'storeUser']);
    });
});
