<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertGameAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $game = (string) $this->route('game');
        $name = ['required', 'string', 'min:2', 'max:64'];

        if (config("nexora.games.$game.riot")) {
            $name[] = 'regex:/^.{3,16}#[A-Za-z0-9]{3,5}$/u';
        }

        return [
            'account_name' => $name,
            'region' => ['nullable', Rule::in(config('nexora.regions'))],
        ];
    }

    public function messages(): array
    {
        return ['account_name.regex' => 'Enter your Riot ID like Name#TAG.'];
    }
}
