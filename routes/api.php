<?php

use App\Http\Controllers\Api\V1\ChatApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {

    // ── Public auth ──────────────────────────────────────────────────────────
    Route::post('/auth/register', [ChatApiController::class, 'register']);
    Route::post('/auth/login',    [ChatApiController::class, 'login']);

    // ── Sanctum-protected ────────────────────────────────────────────────────
    Route::middleware('auth:sanctum')->group(function () {

        // Auth / profile
        Route::post('/auth/logout',        [ChatApiController::class, 'logout']);
        Route::get('/auth/me',             [ChatApiController::class, 'me']);
        Route::patch('/auth/profile',      [ChatApiController::class, 'updateProfile']);
        Route::post('/auth/avatar',        [ChatApiController::class, 'updateAvatar']);
        Route::post('/auth/active-status', [ChatApiController::class, 'setActiveStatus']);

        // Pusher / Reverb private channel auth
        Route::post('/pusher/auth', [ChatApiController::class, 'pusherAuth']);

        // Chat
        Route::prefix('chat')->group(function () {
            Route::get('/contacts',              [ChatApiController::class, 'contacts']);
            Route::get('/search',                [ChatApiController::class, 'search']);
            Route::get('/messages/{user}',       [ChatApiController::class, 'fetchMessages']);
            Route::post('/messages',             [ChatApiController::class, 'sendMessage']);
            Route::post('/messages/{user}/seen', [ChatApiController::class, 'markSeen']);
            Route::delete('/messages/{messageId}', [ChatApiController::class, 'deleteMessage'])
                ->where('messageId', '[0-9a-f\-]{36}');
            Route::delete('/conversations/{user}', [ChatApiController::class, 'deleteConversation']);

            Route::get('/favorites',  [ChatApiController::class, 'getFavorites']);
            Route::post('/favorites', [ChatApiController::class, 'toggleFavorite']);

            Route::get('/blocked-users',       [ChatApiController::class, 'blockedUsers']);
            Route::post('/block/{user}',       [ChatApiController::class, 'blockUser']);
            Route::delete('/block/{user}',     [ChatApiController::class, 'unblockUser']);
        });
    });
});
