<?php

namespace Database\Factories;

use App\Models\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Staff>
 */
class StaffFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'position' => 'Land Records Officer',
            'designation' => null,
        ];
    }

    /**
     * A staff member appointed to the MARPO post.
     */
    public function marpo(): static
    {
        return $this->state(fn (): array => [
            'position' => Staff::MARPO,
            'designation' => null,
        ]);
    }

    /**
     * A staff member holding another post, but designated officer in charge.
     */
    public function oicMarpo(): static
    {
        return $this->state(fn (): array => [
            'position' => 'Land Records Officer',
            'designation' => Staff::OIC_MARPO,
        ]);
    }
}
