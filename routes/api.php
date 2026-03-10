<?php

use App\Http\Controllers\Api\V1\ChatApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [ChatApiController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [ChatApiController::class, 'logout']);

        Route::prefix('chat')->group(function () {
            Route::get('/contacts', [ChatApiController::class, 'contacts']);
            Route::get('/search', [ChatApiController::class, 'search']);
            Route::get('/messages/{user}', [ChatApiController::class, 'fetchMessages']);
            Route::post('/messages', [ChatApiController::class, 'sendMessage']);
            Route::post('/messages/{user}/seen', [ChatApiController::class, 'markSeen']);

            Route::get('/blocked-users', [ChatApiController::class, 'blockedUsers']);
            Route::post('/block/{user}', [ChatApiController::class, 'blockUser']);
            Route::delete('/block/{user}', [ChatApiController::class, 'unblockUser']);
        });
    });
});
