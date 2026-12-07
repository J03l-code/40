<?php

namespace Database\Factories;

use App\Models\Player;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tournament_id' => Tournament::factory(),
            'name' => fake()->firstName().' '.fake()->lastName(),
            'nickname' => null,
            'is_duplicate_name_warned' => false,
        ];
    }
}
