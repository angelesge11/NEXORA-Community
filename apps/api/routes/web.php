<?php

use App\Http\Controllers\DiscordAuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['name' => 'NEXORA API']));

Route::prefix('auth/discord')->group(function () {
    Route::get('redirect', [DiscordAuthController::class, 'redirect'])->middleware('throttle:oauth-start');
    Route::get('callback', [DiscordAuthController::class, 'callback'])->middleware('throttle:oauth-callback');
});
