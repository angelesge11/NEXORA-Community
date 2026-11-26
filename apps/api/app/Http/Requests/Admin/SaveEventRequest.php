<?php

namespace App\Http\Requests\Admin;

use App\Models\Event;
use App\Support\RegistrationRules;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create (POST) and update (PATCH) share these rules; on update every field is optional. */
class SaveEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    private function existing(): ?Event
    {
        $event = $this->route('event');

        return $event instanceof Event ? $event : null;
    }

    public function rules(): array
    {
        $required = $this->existing() ? 'sometimes' : 'required';
        $game = $this->input('game', $this->existing()?->game);
        $game = is_string($game) ? $game : ''; // a forged array value must not crash the request

        return [
            'title' => [$required, 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:4000'],
            'game' => [$required, Rule::in(array_keys(config('nexora.games')))],
            'mode' => [$required, Rule::in(array_keys(config("nexora.games.$game.modes", [])))],
            'starts_at' => [$required, 'date'],
            'registration_opens_at' => [$required, 'date'],
            'registration_closes_at' => [$required, 'date'],
            'check_in_minutes' => [$required, 'integer', 'between:0,1440'],
            'capacity' => [$required, 'integer', 'between:1,1000'],
            'requires_approval' => [$required, 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $event = $this->existing();
            $data = $v->validated();
            $value = fn (string $key) => $data[$key] ?? $event?->{$key};

            $starts = Carbon::parse($value('starts_at'));
            $opens = Carbon::parse($value('registration_opens_at'));
            $closes = Carbon::parse($value('registration_closes_at'));

            if ($opens >= $closes) {
                $v->errors()->add('registration_closes_at', 'Registration must close after it opens.');
            }
            if ($closes > $starts) {
                $v->errors()->add('registration_closes_at', 'Registration must close before the event starts.');
            }
            if (! $event && $starts <= now()) {
                $v->errors()->add('starts_at', 'The start time must be in the future.');
            }

            $game = (string) $value('game');
            $mode = (string) $value('mode');
            if (! array_key_exists($mode, config("nexora.games.$game.modes", []))) {
                $v->errors()->add('mode', 'That mode is not available for this game.');
            }

            if ($event) {
                $occupied = $event->registrations()->whereIn('status', RegistrationRules::OCCUPYING)->count();
                if (isset($data['capacity']) && $data['capacity'] < $occupied) {
                    $v->errors()->add('capacity', "Capacity cannot be lower than the {$occupied} players already registered.");
                }

                $gameChanged = (isset($data['game']) && $data['game'] !== $event->game) || (isset($data['mode']) && $data['mode'] !== $event->mode);
                if ($gameChanged && $event->registrations()->whereIn('status', RegistrationRules::ACTIVE)->exists()) {
                    $v->errors()->add('game', 'The game and mode cannot change once players have registered.');
                }
            }
        });
    }
}
