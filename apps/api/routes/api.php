<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\RegistrationController as AdminRegistrationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventRegistrationController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\MyRegistrationsController;
use App\Http\Controllers\PlayerController;
use Illuminate\Support\Facades\Route;

// Public. Cheap liveness check that does not touch the database (so it never wakes the database).
Route::get('/health', fn () => response()->json(['status' => 'ok']));
Route::get('/players', [PlayerController::class, 'index']);
Route::get('/players/{profile:username}', [PlayerController::class, 'show']);
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{event:slug}', [EventController::class, 'show']);
Route::get('/events/{event:slug}/participants', [EventController::class, 'participants']);

// Authenticated (Sanctum SPA session). `auth` runs before the per-user throttles so they can key on the user ID.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [MeController::class, 'show']);
    Route::get('/me/registrations', [MyRegistrationsController::class, 'index']);
    Route::post('/auth/logout', [MeController::class, 'logout'])->middleware('throttle:logout');

    Route::patch('/me/profile', [MeController::class, 'updateProfile'])->middleware('throttle:profile');

    Route::middleware('throttle:game-accounts')->group(function () {
        Route::put('/me/game-accounts/{game}', [MeController::class, 'upsertGameAccount']);
        Route::delete('/me/game-accounts/{game}', [MeController::class, 'deleteGameAccount']);
    });

    // A player's own registration for an event
    Route::get('/events/{event:slug}/registration', [EventRegistrationController::class, 'show']);
    Route::middleware('throttle:registration')->group(function () {
        Route::post('/events/{event:slug}/registration', [EventRegistrationController::class, 'store']);
        Route::delete('/events/{event:slug}/registration', [EventRegistrationController::class, 'destroy']);
        Route::post('/events/{event:slug}/registration/check-in', [EventRegistrationController::class, 'checkIn']);
    });

    // Organizers only. The `admin` middleware checks the role in the database on every request.
    Route::prefix('admin')->middleware(['admin', 'throttle:admin'])->group(function () {
        Route::get('/events', [AdminEventController::class, 'index']);
        Route::post('/events', [AdminEventController::class, 'store']);
        Route::get('/events/{event}', [AdminEventController::class, 'show']);
        Route::patch('/events/{event}', [AdminEventController::class, 'update']);
        Route::patch('/events/{event}/status', [AdminEventController::class, 'status']);
        Route::delete('/events/{event}', [AdminEventController::class, 'destroy']);

        Route::get('/events/{event}/registrations', [AdminRegistrationController::class, 'index']);
        Route::patch('/events/{event}/registrations/{registration}', [AdminRegistrationController::class, 'update']);

        Route::get('/audit-logs', [AuditLogController::class, 'index']);
    });
});
