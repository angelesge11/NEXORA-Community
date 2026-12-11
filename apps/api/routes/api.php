<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DuoController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\LobbyController;
use App\Http\Controllers\Admin\RoundController;
use App\Http\Controllers\Admin\TournamentController as AdminTournamentController;
use App\Http\Controllers\Admin\RegistrationController as AdminRegistrationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventRegistrationController;
use App\Http\Controllers\MeController;
use App\Http\Controllers\MyRegistrationsController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\TournamentController;
use Illuminate\Support\Facades\Route;

// Public. Cheap liveness check that does not touch the database (so it never wakes the database).
Route::get('/health', fn () => response()->json(['status' => 'ok']));
Route::get('/players', [PlayerController::class, 'index']);
Route::get('/players/{profile:username}', [PlayerController::class, 'show']);
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{event:slug}', [EventController::class, 'show']);
Route::get('/events/{event:slug}/participants', [EventController::class, 'participants']);
Route::get('/events/{event:slug}/tournament', [TournamentController::class, 'show']);
Route::get('/events/{event:slug}/standings', [TournamentController::class, 'standings']);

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

        // Tournaments (Teamfight Tactics). Every action answers with the whole tournament.
        Route::get('/events/{event}/tournament', [AdminTournamentController::class, 'show']);
        Route::post('/events/{event}/tournament', [AdminTournamentController::class, 'store']);
        Route::patch('/events/{event}/tournament', [AdminTournamentController::class, 'update']);
        Route::delete('/events/{event}/tournament', [AdminTournamentController::class, 'destroy']);
        Route::get('/events/{event}/tournament/eligible', [AdminTournamentController::class, 'eligible']);

        Route::post('/events/{event}/tournament/duos', [DuoController::class, 'store']);
        Route::post('/events/{event}/tournament/duos/auto', [DuoController::class, 'auto']);
        Route::delete('/events/{event}/tournament/duos/{duo}', [DuoController::class, 'destroy']);

        Route::post('/events/{event}/tournament/rounds', [RoundController::class, 'store']);
        Route::delete('/events/{event}/tournament/rounds/{round}', [RoundController::class, 'destroy']);
        Route::post('/events/{event}/tournament/rounds/{round}/publish', [RoundController::class, 'publish']);
        Route::post('/events/{event}/tournament/rounds/{round}/reopen', [RoundController::class, 'reopen']);

        Route::put('/events/{event}/tournament/rounds/{round}/lobbies/{lobby}/results', [LobbyController::class, 'results']);
        Route::delete('/events/{event}/tournament/rounds/{round}/lobbies/{lobby}/results', [LobbyController::class, 'clearResults']);
        Route::post('/events/{event}/tournament/rounds/{round}/lobbies/{lobby}/participants', [LobbyController::class, 'add']);
        Route::patch('/events/{event}/tournament/participants/{participant}', [LobbyController::class, 'move']);
        Route::delete('/events/{event}/tournament/participants/{participant}', [LobbyController::class, 'remove']);

        Route::get('/audit-logs', [AuditLogController::class, 'index']);
    });
});
