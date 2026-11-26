<?php

// Requests per minute. Override with env vars; restart the service to apply.
return [
    'api' => (int) env('RATE_LIMIT_API', 60),                    // per IP, all /api/* routes
    'oauth_start' => (int) env('RATE_LIMIT_OAUTH_START', 10),    // per IP
    'oauth_callback' => (int) env('RATE_LIMIT_OAUTH_CALLBACK', 10), // per IP
    'profile' => (int) env('RATE_LIMIT_PROFILE', 10),            // per user
    'game_accounts' => (int) env('RATE_LIMIT_GAME_ACCOUNTS', 10), // per user
    'logout' => (int) env('RATE_LIMIT_LOGOUT', 10),              // per user
    'registration' => (int) env('RATE_LIMIT_REGISTRATION', 10),  // per user: register, cancel, check in
    'admin' => (int) env('RATE_LIMIT_ADMIN', 60),                // per admin user: all /api/admin/* requests

    // How many rightmost X-Forwarded-For entries were appended by infrastructure we trust.
    // 0 (default) = ignore the header and use the TCP peer address (safe, but behind a proxy every
    // visitor then shares one bucket). Render static site -> API is expected to need 1; verify per DEPLOYMENT.md.
    'proxy_hops' => (int) env('TRUSTED_PROXY_HOPS', 0),
];
