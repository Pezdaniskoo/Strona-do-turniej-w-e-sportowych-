<?php

$production = env('APP_ENV', 'production') === 'production';
$frontend = rtrim(env('FRONTEND_URL', 'http://localhost:8787'), '/');
$clientId = env('DISCORD_CLIENT_ID');
if ($production) {
    $path = '/run/secrets/discord_client_secret';
    $secret = filled($clientId) && is_readable($path) ? trim((string) @file_get_contents($path)) : null;
} else {
    $secret = env('DISCORD_CLIENT_SECRET');
}

return [
    'frontend_url' => $frontend,
    'discord' => [
        'client_id' => $clientId,
        'client_secret' => $secret,
        'redirect' => $production
            ? $frontend.'/auth/discord/callback'
            : env('DISCORD_REDIRECT_URI', 'http://localhost:8787/auth/discord/callback'),
        'use_egress' => $production,
    ],
];
