<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Organizer view of a registration: includes the in-game name they linked for this event's game. */
class AdminRegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->user->playerProfile;
        $account = $this->user->gameAccounts->firstWhere('game', $this->event->game);

        return [
            'id' => $this->id,
            'status' => $this->status,
            'waitlist_position' => $this->waitlistPosition(),
            'queued_at' => $this->queued_at->toIso8601String(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'player' => [
                'username' => $profile?->username,
                'display_name' => $profile?->display_name,
                'avatar_url' => $profile?->avatar_url,
                'discord_username' => $this->user->discord_username,
                'game_account' => $account?->account_name,
            ],
        ];
    }
}
