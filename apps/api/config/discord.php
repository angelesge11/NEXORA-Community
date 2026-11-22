<?php

// Discord OAuth2 application credentials. Backend only: never expose these to the frontend.
return [
    'client_id' => env('DISCORD_CLIENT_ID'),
    'client_secret' => env('DISCORD_CLIENT_SECRET'),
    'redirect_uri' => env('DISCORD_REDIRECT_URI', rtrim(env('APP_URL', 'http://localhost:8000'), '/').'/auth/discord/callback'),
    'scopes' => ['identify'],
];
