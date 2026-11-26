<?php

return [
    // Where the React app lives. Users are redirected here after Discord login.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Keep in sync with apps/web/src/lib/constants.ts
    'regions' => ['NA', 'LATAM', 'BR', 'EUW', 'EUNE', 'TR', 'MENA', 'KR', 'JP', 'SEA', 'OCE', 'OTHER'],

    // `riot` games require a Riot ID of the form Name#TAG. `modes` are the competition modes an event can use.
    'games' => [
        'lol' => ['label' => 'League of Legends', 'riot' => true, 'modes' => ['aram' => 'ARAM Mayhem', 'summoners_rift' => "Summoner's Rift"]],
        'tft' => ['label' => 'Teamfight Tactics', 'riot' => true, 'modes' => ['solo' => 'Solo', 'double_up' => 'Double Up']],
        'val' => ['label' => 'VALORANT', 'riot' => true, 'modes' => ['5v5' => '5v5']],
        'cs2' => ['label' => 'Counter-Strike 2', 'riot' => false, 'modes' => ['5v5' => '5v5']],
        'r6' => ['label' => 'Rainbow Six Siege', 'riot' => false, 'modes' => ['5v5' => '5v5']],
    ],
];
