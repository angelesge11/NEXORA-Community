<?php

namespace Database\Factories;

use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Event> */
class EventFactory extends Factory
{
    protected $model = Event::class;

    public function definition(): array
    {
        $starts = now()->addDays(7);

        return [
            'slug' => Str::slug(fake()->unique()->words(3, true)).'-'.Str::lower(Str::random(4)),
            'title' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'game' => 'val',
            'mode' => '5v5',
            'status' => 'published',
            'starts_at' => $starts,
            'registration_opens_at' => now()->subDay(),
            'registration_closes_at' => $starts->copy()->subHour(),
            'check_in_minutes' => 30,
            'capacity' => 4,
            'requires_approval' => false,
        ];
    }

    /** Keep the registration window valid (opens < closes <= starts) for any start time, including past ones. */
    public function startingAt($starts): static
    {
        return $this->state(fn () => [
            'starts_at' => $starts,
            'registration_opens_at' => $starts->copy()->subDays(10),
            'registration_closes_at' => $starts->copy()->subHour(),
        ]);
    }
}
