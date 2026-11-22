<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower($this->input('username'))]);
        }
    }

    public function rules(): array
    {
        return [
            'username' => [
                'sometimes', 'required', 'string', 'min:3', 'max:24', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('player_profiles', 'username')->ignore($this->user()->playerProfile?->id),
            ],
            'display_name' => ['sometimes', 'required', 'string', 'min:1', 'max:40'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:280'],
            'region' => ['sometimes', 'nullable', Rule::in(config('nexora.regions'))],
        ];
    }

    public function messages(): array
    {
        return ['username.regex' => 'Use lowercase letters, numbers and underscores only.'];
    }
}
