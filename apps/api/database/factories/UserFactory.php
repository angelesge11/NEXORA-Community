<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'discord_id' => (string) fake()->unique()->numerify('##################'),
            'discord_username' => fake()->unique()->userName(),
            'discord_global_name' => fake()->name(),
            'discord_avatar' => null,
        ];
    }
}
