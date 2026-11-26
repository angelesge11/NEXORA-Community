<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesPlayers;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use MakesPlayers, RefreshDatabase;

    public function test_it_grants_admin_to_an_existing_user_regardless_of_case(): void
    {
        $user = $this->makePlayer('alpha');

        $this->artisan('nexora:make-admin', ['discord_username' => 'ALPHA_D'])->assertSuccessful();

        $this->assertTrue($user->fresh()->isAdmin());
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.granted', 'subject_id' => $user->id, 'admin_id' => null]);
    }

    public function test_it_can_revoke_admin(): void
    {
        $user = $this->makeAdmin('boss');

        $this->artisan('nexora:make-admin', ['discord_username' => 'boss_d', '--revoke' => true])->assertSuccessful();

        $this->assertFalse($user->fresh()->isAdmin());
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.revoked', 'subject_id' => $user->id]);
    }

    public function test_it_refuses_unknown_users_and_changes_nobody(): void
    {
        $user = $this->makePlayer('alpha');

        $this->artisan('nexora:make-admin', ['discord_username' => 'nobody'])->assertFailed();

        $this->assertFalse($user->fresh()->isAdmin());
        $this->assertSame(0, User::where('role', 'admin')->count());
    }

    public function test_there_is_no_http_route_that_grants_admin(): void
    {
        $user = $this->makePlayer('alpha');
        $this->actingAs($user);

        $this->patchJson('/api/me/profile', ['display_name' => 'X', 'role' => 'admin'])->assertOk();
        $this->postJson('/api/admin/users', ['role' => 'admin'])->assertNotFound();

        $this->assertFalse($user->fresh()->isAdmin());
    }
}
