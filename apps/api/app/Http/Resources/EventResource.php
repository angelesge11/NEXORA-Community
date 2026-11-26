<?php

namespace App\Http\Resources;

use App\Support\RegistrationRules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Public view of an event. Counts only: never who is pending, waitlisted or declined. */
class EventResource extends JsonResource
{
    protected function base(): array
    {
        $registered = (int) ($this->registered_count ?? 0);

        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'game' => $this->game,
            'game_label' => config("nexora.games.{$this->game}.label"),
            'mode' => $this->mode,
            'mode_label' => config("nexora.games.{$this->game}.modes.{$this->mode}"),
            'status' => $this->status,
            'starts_at' => $this->starts_at->toIso8601String(),
            'registration_opens_at' => $this->registration_opens_at->toIso8601String(),
            'registration_closes_at' => $this->registration_closes_at->toIso8601String(),
            'check_in_opens_at' => $this->checkInOpensAt()->toIso8601String(),
            'check_in_minutes' => $this->check_in_minutes,
            'capacity' => $this->capacity,
            'requires_approval' => $this->requires_approval,
            'registered_count' => $registered,
            'waitlist_count' => (int) ($this->waitlist_count ?? 0),
            'spots_left' => max(0, $this->capacity - $registered),
            'registration_state' => RegistrationRules::registrationState(
                $this->status, now(), $this->registration_opens_at, $this->registration_closes_at
            ),
        ];
    }

    public function toArray(Request $request): array
    {
        return $this->base();
    }
}
