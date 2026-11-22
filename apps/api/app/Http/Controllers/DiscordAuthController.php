<?php

namespace App\Http\Controllers;

use App\Services\DiscordOAuth;
use App\Services\PlayerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;

class DiscordAuthController extends Controller
{
    public function __construct(private DiscordOAuth $discord, private PlayerAccountService $accounts) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (! config('discord.client_id') || ! config('discord.client_secret')) {
            return $this->toFrontend('/sign-in?error=not_configured');
        }

        $state = Str::random(40);
        $request->session()->put('discord_oauth_state', $state);

        return redirect()->away($this->discord->authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expected = (string) $request->session()->pull('discord_oauth_state', '');

        if ($request->query('error')) {
            return $this->toFrontend('/sign-in?error=discord_denied');
        }

        if ($expected === '' || ! hash_equals($expected, (string) $request->query('state', ''))) {
            return $this->toFrontend('/sign-in?error=state_invalid');
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return $this->toFrontend('/sign-in?error=discord_failed');
        }

        try {
            $discordUser = $this->discord->fetchUser($code);
        } catch (RuntimeException) {
            return $this->toFrontend('/sign-in?error=discord_failed');
        }

        $user = $this->accounts->loginFromDiscord($discordUser);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return $this->toFrontend($user->wasRecentlyCreated ? '/account?welcome=1' : '/account');
    }

    private function toFrontend(string $path): RedirectResponse
    {
        return redirect()->away(config('nexora.frontend_url').$path);
    }
}
