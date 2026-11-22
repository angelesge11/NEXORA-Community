<?php

namespace Tests\Feature;

use App\Models\PlayerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiscordAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'discord.client_id' => 'cid', 'discord.client_secret' => 'secret',
            'discord.redirect_uri' => 'http://localhost:8000/auth/discord/callback',
            'nexora.frontend_url' => 'http://localhost:5173',
        ]);
    }

    private function fakeDiscord(array $user = []): void
    {
        // Drop any earlier fake first: with stacked fakes the FIRST matching stub wins, so a second call would be ignored.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'discord.com/api/oauth2/token' => Http::response(['access_token' => 'tok']),
            'discord.com/api/users/@me' => Http::response($user + [
                'id' => '111222333', 'username' => 'Kael.ith', 'global_name' => 'Kaelith', 'avatar' => 'abc123',
            ]),
        ]);
    }

    private function hitCallback(string $state = 'good')
    {
        return $this->withSession(['discord_oauth_state' => 'good'])
            ->get('/auth/discord/callback?code=xyz&state='.$state);
    }

    public function test_redirect_sends_user_to_discord_with_state_and_identify_scope(): void
    {
        $res = $this->get('/auth/discord/redirect');

        $res->assertRedirectContains('https://discord.com/oauth2/authorize');
        $res->assertRedirectContains('client_id=cid');
        $res->assertRedirectContains('scope=identify');
        $this->assertNotEmpty(session('discord_oauth_state'));
        $this->assertStringNotContainsString('secret', $res->headers->get('Location'));
    }

    public function test_redirect_without_credentials_returns_to_frontend_with_error(): void
    {
        config(['discord.client_id' => null]);

        $this->get('/auth/discord/redirect')->assertRedirect('http://localhost:5173/sign-in?error=not_configured');
    }

    public function test_callback_rejects_invalid_state(): void
    {
        $this->fakeDiscord();

        $this->hitCallback('forged')->assertRedirect('http://localhost:5173/sign-in?error=state_invalid');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_callback_handles_user_denying_access(): void
    {
        $this->get('/auth/discord/callback?error=access_denied')
            ->assertRedirect('http://localhost:5173/sign-in?error=discord_denied');
    }

    public function test_callback_handles_discord_failure(): void
    {
        Http::fake(['discord.com/api/oauth2/token' => Http::response([], 400)]);

        $this->hitCallback()->assertRedirect('http://localhost:5173/sign-in?error=discord_failed');
        $this->assertGuest();
    }

    public function test_first_login_creates_user_and_profile(): void
    {
        $this->fakeDiscord();

        $this->hitCallback()->assertRedirect('http://localhost:5173/account?welcome=1');

        $this->assertAuthenticated();
        $user = User::firstWhere('discord_id', '111222333');
        $this->assertNotNull($user);
        $this->assertSame('player', $user->role);
        $profile = $user->playerProfile;
        $this->assertSame('kael_ith', $profile->username);
        $this->assertSame('Kaelith', $profile->display_name);
        $this->assertStringContainsString('cdn.discordapp.com/avatars/111222333/abc123', $profile->avatar_url);
    }

    public function test_returning_login_reuses_account_and_keeps_profile_edits(): void
    {
        $this->fakeDiscord();
        $this->hitCallback();
        PlayerProfile::first()->update(['display_name' => 'Custom Name', 'bio' => 'hello']);
        auth()->guard('web')->logout();

        $this->fakeDiscord(['username' => 'renamed', 'avatar' => 'newhash']);
        $this->hitCallback()->assertRedirect('http://localhost:5173/account');

        $this->assertSame(1, User::count());
        $this->assertSame(1, PlayerProfile::count());
        $profile = PlayerProfile::first();
        $this->assertSame('Custom Name', $profile->display_name);
        $this->assertSame('hello', $profile->bio);
        $this->assertSame('kael_ith', $profile->username);
        $this->assertStringContainsString('newhash', $profile->avatar_url);
        $this->assertSame('renamed', User::first()->discord_username);
    }

    public function test_username_collisions_get_a_suffix(): void
    {
        $this->fakeDiscord();
        $this->hitCallback();
        auth()->guard('web')->logout();

        $this->fakeDiscord(['id' => '999', 'username' => 'Kael.ith']);
        $this->hitCallback();

        $this->assertEqualsCanonicalizing(['kael_ith', 'kael_ith2'], PlayerProfile::pluck('username')->all());
    }
}
