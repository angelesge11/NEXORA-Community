<?php

use App\Http\Controllers\MeController;
use App\Http\Controllers\PlayerController;
use Illuminate\Support\Facades\Route;

// Public. Cheap liveness check that does not touch the database (so it never wakes Neon).
Route::get('/health', fn () => response()->json(['status' => 'ok']));
Route::get('/players', [PlayerController::class, 'index']);
Route::get('/players/{profile:username}', [PlayerController::class, 'show']);

// Authenticated (Sanctum SPA session). `auth` runs before the per-user throttles so they can key on the user ID.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [MeController::class, 'show']);
    Route::post('/auth/logout', [MeController::class, 'logout'])->middleware('throttle:logout');

    Route::patch('/me/profile', [MeController::class, 'updateProfile'])->middleware('throttle:profile');

    Route::middleware('throttle:game-accounts')->group(function () {
        Route::put('/me/game-accounts/{game}', [MeController::class, 'upsertGameAccount']);
        Route::delete('/me/game-accounts/{game}', [MeController::class, 'deleteGameAccount']);
    });
});
