<?php

namespace Tests\Feature;

use App\Models\PlayerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function player(string $username = 'alpha'): User
    {
        $user = User::factory()->create();
        $user->playerProfile()->create(['username' => $username, 'display_name' => ucfirst($username)]);

        return $user;
    }

    public function test_api_responses_carry_security_headers_and_are_never_cacheable(): void
    {
        $res = $this->getJson('/api/players');

        $res->assertOk();
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $res->headers->get('X-Frame-Options'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString("default-src 'none'", $res->headers->get('Content-Security-Policy'));
    }

    public function test_oauth_redirects_are_not_cacheable(): void
    {
        config(['discord.client_id' => 'cid', 'discord.client_secret' => 'secret']);

        $res = $this->get('/auth/discord/redirect');

        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
    }

    public function test_unauthenticated_requests_get_json_401_not_a_redirect(): void
    {
        $this->get('/api/me', ['Accept' => 'text/html'])->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_errors_never_leak_internals(): void
    {
        config(['app.debug' => false]); // production setting; with debug on Laravel intentionally returns stack traces

        $res = $this->getJson('/api/players/does-not-exist');

        $res->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        foreach (['vendor', 'Illuminate', 'Models', 'PlayerProfile', 'trace', 'exception'] as $leak) {
            $this->assertStringNotContainsString($leak, $res->getContent());
        }
    }

    public function test_public_profile_serialization_is_an_allowlist(): void
    {
        $user = $this->player();
        $user->gameAccounts()->create(['game' => 'val', 'account_name' => 'Alpha#PH1']);

        $data = $this->getJson('/api/players/alpha')->assertOk()->json('data');

        $this->assertEqualsCanonicalizing(
            ['username', 'display_name', 'bio', 'region', 'avatar_url', 'member_since', 'game_accounts'],
            array_keys($data)
        );
        $this->assertEqualsCanonicalizing(['game', 'account_name', 'region'], array_keys($data['game_accounts'][0]));
    }

    public function test_mass_assignment_cannot_set_protected_fields(): void
    {
        $user = $this->player();
        $this->actingAs($user);

        $this->patchJson('/api/me/profile', [
            'display_name' => 'X', 'user_id' => 999, 'id' => 999, 'role' => 'admin', 'discord_id' => '1',
        ])->assertOk();

        $this->assertSame('player', $user->fresh()->role);
        $this->assertNotSame('1', $user->fresh()->discord_id);
        $this->assertSame($user->id, PlayerProfile::first()->user_id);
    }

    public function test_usernames_are_normalised_and_unique_case_insensitively(): void
    {
        $this->player('taken');
        $this->actingAs($this->player('alpha'));

        $this->patchJson('/api/me/profile', ['username' => 'TAKEN'])->assertJsonValidationErrors('username');
        $this->patchJson('/api/me/profile', ['username' => 'New_Name'])->assertOk()->assertJsonPath('profile.username', 'new_name');
    }

    public function test_users_cannot_touch_other_users_game_accounts_or_profiles(): void
    {
        $victim = $this->player('victim');
        $victim->gameAccounts()->create(['game' => 'val', 'account_name' => 'Victim#0001']);
        $this->actingAs($this->player('attacker'));

        // The API has no user identifier input at all, so every write is scoped to the signed-in user.
        $this->deleteJson('/api/me/game-accounts/val')->assertOk();
        $this->patchJson('/api/me/profile', ['display_name' => 'Hacked'])->assertOk();

        $this->assertSame(1, $victim->gameAccounts()->count());
        $this->assertSame('Victim', $victim->playerProfile->fresh()->display_name);
    }

    public function test_search_input_is_treated_as_data_not_sql(): void
    {
        $this->player('alpha');

        $this->getJson("/api/players?search=".urlencode("' OR 1=1 --"))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/players?search='.urlencode('alp\\'))->assertOk();
        $this->assertSame(1, User::count());
    }

    public function test_discord_tokens_are_never_sent_to_the_browser_or_stored(): void
    {
        config([
            'discord.client_id' => 'cid', 'discord.client_secret' => 'secret',
            'nexora.frontend_url' => 'http://localhost:5173',
        ]);
        Http::fake([
            'discord.com/api/oauth2/token' => Http::response(['access_token' => 'SECRET-ACCESS-TOKEN', 'refresh_token' => 'SECRET-REFRESH']),
            'discord.com/api/users/@me' => Http::response(['id' => '42', 'username' => 'kael', 'global_name' => 'Kael', 'avatar' => null]),
        ]);

        $res = $this->withSession(['discord_oauth_state' => 's'])->get('/auth/discord/callback?code=c&state=s');

        $headers = json_encode($res->headers->all());
        $this->assertStringNotContainsString('SECRET-ACCESS-TOKEN', $headers.$res->getContent());
        $this->assertStringNotContainsString('SECRET-REFRESH', $headers.$res->getContent());
        $this->assertStringNotContainsString('secret', $res->headers->get('Location'));
        $this->assertStringNotContainsString('SECRET', json_encode(User::first()->getAttributes()));
    }

    public function test_login_authenticates_and_consumes_the_oauth_state(): void
    {
        // Session ID regeneration (session()->regenerate() in DiscordAuthController::callback) is verified by code
        // review only: the HTTP test client does not carry session cookies between requests, so it cannot be asserted here.
        config(['discord.client_id' => 'cid', 'discord.client_secret' => 'secret', 'nexora.frontend_url' => 'http://localhost:5173']);
        Http::fake([
            'discord.com/api/oauth2/token' => Http::response(['access_token' => 't']),
            'discord.com/api/users/@me' => Http::response(['id' => '42', 'username' => 'kael']),
        ]);

        $this->withSession(['discord_oauth_state' => 's'])->get('/auth/discord/callback?code=c&state=s');

        $this->assertAuthenticated();
        $this->assertNull(session('discord_oauth_state'), 'the state must be single-use');
    }

    public function test_csrf_is_enforced_for_stateful_spa_requests(): void
    {
        // Laravel skips CSRF in the "testing" environment; switch it off to exercise the real protection.
        $this->app['env'] = 'local';
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->actingAs($this->player());

        $this->patchJson('/api/me/profile', ['display_name' => 'X'], ['Origin' => 'http://localhost:5173'])
            ->assertStatus(419);
    }
}
