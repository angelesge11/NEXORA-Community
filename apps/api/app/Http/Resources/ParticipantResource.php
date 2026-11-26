<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Public participant line: only registered and checked-in players are ever listed, with public profile fields. */
class ParticipantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->user->playerProfile;

        return [
            'username' => $profile->username,
            'display_name' => $profile->display_name,
            'avatar_url' => $profile->avatar_url,
            'checked_in' => $this->status === 'checked_in',
        ];
    }
}
