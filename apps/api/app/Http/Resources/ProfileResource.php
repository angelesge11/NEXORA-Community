<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Public view of a player. Never includes Discord ID, role, or login data. */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'username' => $this->username,
            'display_name' => $this->display_name,
            'bio' => $this->bio,
            'region' => $this->region,
            'avatar_url' => $this->avatar_url,
            'member_since' => $this->created_at->toIso8601String(),
            'game_accounts' => $this->user->gameAccounts
                ->sortBy('game')->values()
                ->map(fn ($a) => ['game' => $a->game, 'account_name' => $a->account_name, 'region' => $a->region]),
        ];
    }
}
