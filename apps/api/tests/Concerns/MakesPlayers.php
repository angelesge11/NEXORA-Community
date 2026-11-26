<?php

namespace Tests\Concerns;

use App\Models\User;

trait MakesPlayers
{
    /** A signed-up player with a profile and (by default) a linked VALORANT account. */
    protected function makePlayer(string $username = 'alpha', ?string $game = 'val'): User
    {
        $user = User::factory()->create(['discord_username' => $username.'_d']);
        $user->playerProfile()->create(['username' => str_pad($username, 3, '_'), 'display_name' => ucfirst($username)]);

        if ($game) {
            $user->gameAccounts()->create([
                'game' => $game,
                'account_name' => in_array($game, ['cs2', 'r6'], true) ? 'name_'.$username : ucfirst($username).'#0001',
            ]);
        }

        return $user;
    }

    protected function makeAdmin(string $username = 'boss'): User
    {
        $user = $this->makePlayer($username, null);
        $user->forceFill(['role' => 'admin'])->save();

        return $user;
    }
}

