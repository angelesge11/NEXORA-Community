<?php

namespace Tests\Feature;

use App\Models\PlayerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    private function player(string $username = 'alpha'): User
    {
        $user = User::factory()->create();
        $user->playerProfile()->create(['username' => $username, 'display_name' => ucfirst($username)]);

        return $user;
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->patchJson('/api/me/profile', ['bio' => 'x'])->assertUnauthorized();
        $this->putJson('/api/me/game-accounts/val', ['account_name' => 'A#1234'])->assertUnauthorized();
    }

    public function test_me_returns_own_profile_without_discord_id(): void
    {
        $user = $this->player();
        Sanctum::actingAs($user);

        $this->getJson('/api/me')->assertOk()
            ->assertJsonPath('profile.username', 'alpha')
            ->assertJsonMissingPath('discord_id');
    }

    public function test_profile_can_be_updated(): void
    {
        Sanctum::actingAs($this->player());

        $this->patchJson('/api/me/profile', [
            'display_name' => 'Alpha Prime', 'bio' => 'Support main.', 'region' => 'SEA', 'username' => 'Alpha_2',
        ])->assertOk()
            ->assertJsonPath('profile.display_name', 'Alpha Prime')
            ->assertJsonPath('profile.username', 'alpha_2')
            ->assertJsonPath('profile.region', 'SEA');
    }

    public function test_profile_validation(): void
    {
        $this->player('taken');
        Sanctum::actingAs($this->player());

        $this->patchJson('/api/me/profile', ['username' => 'taken'])->assertJsonValidationErrors('username');
        $this->patchJson('/api/me/profile', ['username' => 'bad name!'])->assertJsonValidationErrors('username');
        $this->patchJson('/api/me/profile', ['region' => 'MARS'])->assertJsonValidationErrors('region');
        $this->patchJson('/api/me/profile', ['bio' => str_repeat('a', 281)])->assertJsonValidationErrors('bio');
        $this->patchJson('/api/me/profile', ['display_name' => ''])->assertJsonValidationErrors('display_name');
    }

    public function test_user_cannot_change_role_via_profile_endpoint(): void
    {
        $user = $this->player();
        Sanctum::actingAs($user);

        $this->patchJson('/api/me/profile', ['display_name' => 'X', 'role' => 'admin'])->assertOk();
        $this->assertSame('player', $user->fresh()->role);
    }

    public function test_game_accounts_upsert_validate_and_delete(): void
    {
        $user = $this->player();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/game-accounts/val', ['account_name' => 'Hexa#PH1'])->assertOk()
            ->assertJsonPath('profile.game_accounts.0.game', 'val');
        $this->putJson('/api/me/game-accounts/val', ['account_name' => 'Hexa#PH2'])->assertOk();
        $this->assertSame(1, $user->gameAccounts()->count());

        $this->putJson('/api/me/game-accounts/val', ['account_name' => 'NoTag'])->assertJsonValidationErrors('account_name');
        $this->putJson('/api/me/game-accounts/cs2', ['account_name' => 'hexa_cs'])->assertOk();
        $this->putJson('/api/me/game-accounts/fortnite', ['account_name' => 'x#1234'])->assertNotFound();

        $this->deleteJson('/api/me/game-accounts/val')->assertOk();
        $this->assertSame(['cs2'], $user->gameAccounts()->pluck('game')->all());
    }

    public function test_game_accounts_are_scoped_to_the_signed_in_user(): void
    {
        $other = $this->player('other');
        $other->gameAccounts()->create(['game' => 'val', 'account_name' => 'Them#0001']);
        Sanctum::actingAs($this->player());

        $this->deleteJson('/api/me/game-accounts/val')->assertOk();
        $this->assertSame(1, $other->gameAccounts()->count());
    }

    public function test_public_profile_hides_private_fields(): void
    {
        $user = $this->player();
        $user->gameAccounts()->create(['game' => 'lol', 'account_name' => 'Alpha#EUW']);

        $res = $this->getJson('/api/players/alpha')->assertOk()
            ->assertJsonPath('data.username', 'alpha')
            ->assertJsonPath('data.game_accounts.0.game', 'lol');
        $this->assertStringNotContainsString($user->discord_id, $res->getContent());
        $this->assertStringNotContainsString('role', $res->getContent());
    }

    public function test_unknown_player_returns_404(): void
    {
        $this->getJson('/api/players/nobody')->assertNotFound();
    }

    public function test_directory_lists_and_searches(): void
    {
        $this->player('alpha');
        $this->player('bravo');

        $this->getJson('/api/players')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/players?search=brav')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/players?search=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_logout_ends_session(): void
    {
        $user = $this->player();
        $this->actingAs($user);

        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }
}
