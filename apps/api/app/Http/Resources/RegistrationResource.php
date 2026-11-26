<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A player's own registration. */
class RegistrationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->status,
            'waitlist_position' => $this->waitlistPosition(),
            'queued_at' => $this->queued_at->toIso8601String(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'event' => $this->whenLoaded('event', fn () => [
                'slug' => $this->event->slug,
                'title' => $this->event->title,
                'game' => $this->event->game,
                'game_label' => config("nexora.games.{$this->event->game}.label"),
                'status' => $this->event->status,
                'starts_at' => $this->event->starts_at->toIso8601String(),
            ]),
        ];
    }
}
