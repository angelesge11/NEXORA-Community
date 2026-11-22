<?php

namespace App\Services;

use App\Models\PlayerProfile;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlayerAccountService
{
    /**
     * Create the user and a basic profile on first login; on later logins refresh Discord
     * identity fields only (never overwrite profile fields the player has edited).
     * Retries if two first-logins race on the unique constraints.
     */
    public function loginFromDiscord(array $discord): User
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => $this->upsert($discord));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    private function upsert(array $d): User
    {
        $avatar = isset($d['avatar'])
            ? "https://cdn.discordapp.com/avatars/{$d['id']}/{$d['avatar']}.png?size=256"
            : null;

        $fields = [
            'discord_username' => $d['username'],
            'discord_global_name' => $d['global_name'] ?? null,
            'discord_avatar' => $d['avatar'] ?? null,
            'last_login_at' => now(),
        ];

        $user = User::where('discord_id', (string) $d['id'])->lockForUpdate()->first();

        if ($user) {
            $user->update($fields);
        } else {
            $user = User::create(['discord_id' => (string) $d['id']] + $fields);
        }

        $profile = $user->playerProfile;

        if (! $profile) {
            $user->playerProfile()->create([
                'username' => $this->uniqueUsername($d['username']),
                'display_name' => Str::limit($d['global_name'] ?? $d['username'], 40, ''),
                'avatar_url' => $avatar,
            ]);
        } else {
            $profile->update(['avatar_url' => $avatar]);
        }

        return $user->load('playerProfile');
    }

    private function uniqueUsername(string $base): string
    {
        $slug = Str::of($base)->ascii()->lower()->replaceMatches('/[^a-z0-9_]+/', '_')->trim('_')->limit(18, '')->toString();

        if (strlen($slug) < 3) {
            $slug = 'player_'.$slug;
        }

        $candidate = $slug;
        for ($i = 2; PlayerProfile::where('username', $candidate)->exists(); $i++) {
            $candidate = $slug.$i;
        }

        return $candidate;
    }
}
