<?php

/*
 * Add to routes/api.php (Laravel example).
 *
 * Add "throttle" to limit API costs per user.
 */

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:20,1')->group(function () {
    Route::post('/chat', [ChatController::class, 'ask']);
    Route::post('/chat/stream', [ChatController::class, 'stream']);
});

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::get('/chat/conversations', [ChatController::class, 'conversations']);
    Route::get('/chat/conversations/{id}', [ChatController::class, 'show']);
    Route::delete('/chat/conversations/{id}', [ChatController::class, 'destroy']);
});
