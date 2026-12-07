<?php

namespace Database\Factories;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tournament>
 */
class TournamentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_user_id' => User::factory(),
            'name' => 'Campeonato '.fake()->city(),
            'description' => fake()->sentence(),
            'event_date' => now()->addDays(3)->toDateString(),
            'venue' => 'Club Social '.fake()->lastName(),
            'visibility' => TournamentVisibility::Public,
            'status' => TournamentStatus::Draft,
            'format' => TournamentFormat::SingleElimination,
            'format_config' => ['third_place_match' => false],
            'max_simultaneous_matches' => 2,
            'decks_count' => 2,
            'estimated_match_minutes' => 30,
            'break_minutes' => 5,
            'judges_available' => 2,
            'version' => 1,
        ];
    }
}
