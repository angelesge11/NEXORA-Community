<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'discord.client_id' => 'cid', 'discord.client_secret' => 'secret',
            'nexora.frontend_url' => 'http://localhost:5173',
            'ratelimits.proxy_hops' => 0,
        ]);
    }

    private function player(string $username): User
    {
        $user = User::factory()->create();
        $user->playerProfile()->create(['username' => $username, 'display_name' => ucfirst($username)]);

        return $user;
    }

    private function assertRateLimitedJson($response): void
    {
        $response->assertStatus(429)
            ->assertJsonStructure(['message', 'code', 'retry_after'])
            ->assertJsonPath('code', 'rate_limited');
        $this->assertNotEmpty($response->headers->get('Retry-After'));
    }

    public function test_general_api_is_limited_per_ip_with_consistent_json(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/health')->assertOk();
        }

        $this->assertRateLimitedJson($this->getJson('/api/health'));
    }

    public function test_limits_are_configurable(): void
    {
        config(['ratelimits.api' => 2]);

        $this->getJson('/api/health')->assertOk();
        $this->getJson('/api/health')->assertOk();
        $this->assertRateLimitedJson($this->getJson('/api/health'));
    }

    public function test_oauth_start_is_limited_and_browsers_are_sent_back_to_sign_in(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get('/auth/discord/redirect')->assertRedirectContains('discord.com');
        }

        $this->get('/auth/discord/redirect')->assertRedirect('http://localhost:5173/sign-in?error=rate_limited');
        $this->assertRateLimitedJson($this->getJson('/auth/discord/redirect'));
    }

    public function test_oauth_callback_is_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get('/auth/discord/callback?state=x&code=y')->assertRedirect('http://localhost:5173/sign-in?error=state_invalid');
        }

        $this->get('/auth/discord/callback?state=x&code=y')->assertRedirect('http://localhost:5173/sign-in?error=rate_limited');
    }

    public function test_profile_updates_are_limited_per_user_not_per_ip(): void
    {
        $a = $this->player('alpha');
        $b = $this->player('bravo');

        Sanctum::actingAs($a);
        for ($i = 0; $i < 10; $i++) {
            $this->patchJson('/api/me/profile', ['display_name' => "A$i"])->assertOk();
        }
        $this->assertRateLimitedJson($this->patchJson('/api/me/profile', ['display_name' => 'again']));

        // Same IP, different user: unaffected.
        Sanctum::actingAs($b);
        $this->patchJson('/api/me/profile', ['display_name' => 'B'])->assertOk();
    }

    public function test_game_account_updates_are_limited_per_user(): void
    {
        Sanctum::actingAs($this->player('alpha'));

        for ($i = 0; $i < 10; $i++) {
            $this->putJson('/api/me/game-accounts/cs2', ['account_name' => "name$i"])->assertOk();
        }

        $this->assertRateLimitedJson($this->putJson('/api/me/game-accounts/cs2', ['account_name' => 'again']));
    }

    public function test_logout_is_limited_per_user(): void
    {
        Sanctum::actingAs($this->player('alpha'));

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/logout')->assertNoContent();
            Sanctum::actingAs(User::first()); // logout clears the guard; keep acting as the same user
        }

        $this->assertRateLimitedJson($this->postJson('/api/auth/logout'));
    }

    public function test_forged_forwarded_for_entries_cannot_dodge_the_ip_limit(): void
    {
        config(['ratelimits.proxy_hops' => 1, 'ratelimits.api' => 3]);

        // Real client 203.0.113.9; the trusted proxy appended 76.76.21.21. The attacker varies only the left side.
        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3'] as $spoof) {
            $this->getJson('/api/health', ['X-Forwarded-For' => "$spoof, 203.0.113.9, 76.76.21.21"])->assertOk();
        }
        $this->assertRateLimitedJson(
            $this->getJson('/api/health', ['X-Forwarded-For' => '4.4.4.4, 203.0.113.9, 76.76.21.21'])
        );

        // A genuinely different client is counted separately.
        $this->getJson('/api/health', ['X-Forwarded-For' => '198.51.100.5, 76.76.21.21'])->assertOk();
    }

    public function test_default_config_ignores_forwarded_for_completely(): void
    {
        config(['ratelimits.proxy_hops' => 0, 'ratelimits.api' => 2]);

        $this->getJson('/api/health', ['X-Forwarded-For' => '1.1.1.1'])->assertOk();
        $this->getJson('/api/health', ['X-Forwarded-For' => '2.2.2.2'])->assertOk();
        $this->assertRateLimitedJson($this->getJson('/api/health', ['X-Forwarded-For' => '3.3.3.3']));
    }
}
