<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Minimal Discord OAuth2 (authorization code flow, `identify` scope). */
class DiscordOAuth
{
    private const AUTHORIZE = 'https://discord.com/oauth2/authorize';
    private const TOKEN = 'https://discord.com/api/oauth2/token';
    private const ME = 'https://discord.com/api/users/@me';

    public function authorizeUrl(string $state): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => config('discord.client_id'),
            'redirect_uri' => config('discord.redirect_uri'),
            'response_type' => 'code',
            'scope' => implode(' ', config('discord.scopes')),
            'state' => $state,
            'prompt' => 'none',
        ]);
    }

    /** Exchange the code and return the Discord user payload. @throws RuntimeException */
    public function fetchUser(string $code): array
    {
        $token = Http::asForm()->acceptJson()->post(self::TOKEN, [
            'client_id' => config('discord.client_id'),
            'client_secret' => config('discord.client_secret'),
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => config('discord.redirect_uri'),
        ]);

        if ($token->failed() || ! $token->json('access_token')) {
            throw new RuntimeException('Discord token exchange failed.');
        }

        $me = Http::withToken($token->json('access_token'))->acceptJson()->get(self::ME);

        if ($me->failed() || ! $me->json('id') || ! $me->json('username')) {
            throw new RuntimeException('Discord user lookup failed.');
        }

        return $me->json();
    }
}
