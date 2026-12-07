<?php

namespace Database\Factories;

use App\Models\Team;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tournament_id' => Tournament::factory(),
            'code' => 'P-'.strtoupper(Str::random(4)),
            'name' => fake()->firstName().' y '.fake()->firstName(),
            'is_auto_named' => true,
            'color' => '#16583D',
            'status' => 'active',
        ];
    }
}
