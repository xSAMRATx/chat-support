<?php
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SupportController;
use Illuminate\Support\Facades\Route;

// Auth
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/heartbeat', [AuthController::class, 'heartbeat']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Conversations / tickets
    Route::get('/conversations', [SupportController::class, 'index']);
    Route::post('/conversations', [SupportController::class, 'store']);
    Route::get('/conversations/{conversation}', [SupportController::class, 'show']);
    Route::patch('/conversations/{conversation}', [SupportController::class, 'update']);
    Route::post('/conversations/{conversation}/messages', [SupportController::class, 'sendMessage']);
    Route::post('/conversations/{conversation}/read', [SupportController::class, 'markRead']);
    Route::post('/conversations/{conversation}/typing', [SupportController::class, 'typing']);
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
