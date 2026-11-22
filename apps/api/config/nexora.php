<?php

return [
    // Where the React app lives. Users are redirected here after Discord login.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Keep in sync with apps/web/src/lib/constants.ts
    'regions' => ['NA', 'LATAM', 'BR', 'EUW', 'EUNE', 'TR', 'MENA', 'KR', 'JP', 'SEA', 'OCE', 'OTHER'],

    // `riot` games require a Riot ID of the form Name#TAG.
    'games' => [
        'lol' => ['label' => 'League of Legends', 'riot' => true],
        'tft' => ['label' => 'Teamfight Tactics', 'riot' => true],
        'val' => ['label' => 'VALORANT', 'riot' => true],
        'cs2' => ['label' => 'Counter-Strike 2', 'riot' => false],
        'r6' => ['label' => 'Rainbow Six Siege', 'riot' => false],
    ],
];
