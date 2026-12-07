<?php

namespace Tests\Feature;

use App\Enums\TournamentFormat;
use App\Models\User;
use App\Services\Standings\TieBreakerService;
use App\Services\Tournament\MatchScheduler;
use App\Services\Tournament\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebUiAndApiV1Test extends TestCase
{
    use RefreshDatabase;

    public function test_all_tournament_web_views_and_wizard_render_cleanly(): void
    {
        $user = User::factory()->create();

        // Wizard Step 1 -> creates tournament
        $this->actingAs($user)->get(route('tournaments.create'))->assertOk();
        $this->actingAs($user)->post(route('tournaments.store'), [
            'name' => 'Copa UI B40',
            'venue' => 'Cuenca',
            'visibility' => 'public',
        ])->assertRedirect();

        $tournament = $user->ownedTournaments()->firstOrFail();

        // Wizard steps 2..6
        $this->actingAs($user)->post(route('teams.import', $tournament), [
            'bulk_text' => "Juan, Pedro\nMaria, Luisa\nCarlos, Andres\nElena, Sofia",
        ])->assertRedirect();

        $this->actingAs($user)->get(route('tournaments.wizard.step', [$tournament, 2]))->assertOk()->assertSee('Juan y Pedro');
        $this->actingAs($user)->get(route('tournaments.wizard.step', [$tournament, 3]))->assertOk();
        $this->actingAs($user)->post(route('tournaments.wizard.update', [$tournament, 3]), ['format' => 'single_elimination'])->assertRedirect();
        $this->actingAs($user)->get(route('tournaments.wizard.step', [$tournament, 4]))->assertOk();
        $this->actingAs($user)->get(route('tournaments.wizard.step', [$tournament, 5]))->assertOk();
        $this->actingAs($user)->get(route('tournaments.wizard.step', [$tournament, 6]))->assertOk();

        // Launch tournament
        $this->actingAs($user)->post(route('tournaments.launch', $tournament), ['launch_mode' => 'start'])->assertRedirect();

        // All tournament views return 200
        $this->actingAs($user)->get(route('tournaments.show', $tournament))->assertOk();
        $this->actingAs($user)->get(route('tournaments.brackets', $tournament))->assertOk();
        $this->actingAs($user)->get(route('tournaments.live', $tournament))->assertOk();
        $this->actingAs($user)->get(route('tournaments.big-screen', $tournament))->assertOk();
        $this->actingAs($user)->get(route('tournaments.stats', $tournament))->assertOk();
        $this->actingAs($user)->get(route('tournaments.share', $tournament))->assertOk();
        $this->actingAs($user)->get(route('tournaments.audit', $tournament))->assertOk();
        $this->actingAs($user)->get(route('exports.printable', $tournament))->assertOk();

        // Scorer page renders
        $match = $tournament->matches()->where('is_bye', false)->firstOrFail();
        $this->actingAs($user)->get(route('scorer.show', [$tournament, $match]))->assertOk();

        // Profile page renders & updates
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->actingAs($user)->get(route('profile.export'))->assertOk();
    }

    public function test_one_step_quick_setup_launches_tournament_and_assigns_tables(): void
    {
        $user = User::factory()->create();

        $res = $this->actingAs($user)->post(route('tournaments.quick-launch'), [
            'name' => 'Torneo Rápido del Barrio',
            'quick_format' => 'single_elimination',
            'tables_count' => 2,
            'best_of' => 3,
            'pairs_text' => "Ana, Carlos\nMaría, Luis\nSofía, Diego\nLaura, Pedro",
        ]);

        $tournament = $user->ownedTournaments()->latest('id')->firstOrFail();
        $res->assertRedirect(route('tournaments.show', $tournament));
        $this->assertSame(4, $tournament->teams()->count());
        $this->assertSame(2, $tournament->matches()->whereNotNull('table_id')->count());
    }

    public function test_api_v1_end_to_end_lifecycle(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok');

        $createRes = $this->actingAs($user)->postJson('/api/v1/tournaments', [
            'name' => 'API Campeonato 40',
            'format' => 'round_robin',
            'tables_count' => 2,
            'decks_count' => 1, // Only 1 deck available -> max simultaneous = 1!
        ])->assertCreated();

        $slug = $createRes->json('data.slug');

        foreach ([['P1', 'P2'], ['P3', 'P4'], ['P5', 'P6']] as [$a, $b]) {
            $this->actingAs($user)->postJson("/api/v1/tournaments/{$slug}/teams", [
                'player_1' => $a,
                'player_2' => $b,
            ])->assertCreated();
        }

        $this->actingAs($user)->postJson("/api/v1/tournaments/{$slug}/start")->assertOk();
        $matchesRes = $this->actingAs($user)->getJson("/api/v1/tournaments/{$slug}/matches")->assertOk();
        $firstReal = collect($matchesRes->json('data'))->firstWhere('is_bye', false);

        $this->actingAs($user)->postJson("/api/v1/tournaments/{$slug}/matches/{$firstReal['id']}/score", [
            'team_id' => $firstReal['team_a_id'],
            'event_type' => 'caida',
            'operation_uuid' => 'api-op-1',
        ])->assertOk();

        $this->actingAs($user)->getJson("/api/v1/tournaments/{$slug}/standings")->assertOk();
        $this->actingAs($user)->getJson("/api/v1/tournaments/{$slug}/updates")->assertOk();
    }

    public function test_scheduler_enforces_decks_limit_even_with_more_tables(): void
    {
        $owner = User::factory()->create();
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);
        /** @var MatchScheduler $scheduler */
        $scheduler = app(MatchScheduler::class);

        $t = $tService->createTournament([
            'name' => 'Barajas Limitadas',
            'format' => TournamentFormat::SingleElimination,
            'tables_count' => 4,
            'decks_count' => 2, // 4 tables, but only 2 physical decks!
            'max_simultaneous_matches' => 4,
        ], $owner)['tournament'];

        for ($i = 1; $i <= 8; $i++) {
            $tService->addTeam($t, "A{$i}", "B{$i}", null, null, $owner);
        }
        $tService->startTournament($t, $owner, 'DECK-LIMIT');

        $this->assertSame(2, $scheduler->effectiveSimultaneousLimit($t));
        $assigned = $scheduler->autoAssignAvailableTables($t, $owner);
        $this->assertCount(2, $assigned);
    }

    public function test_three_way_tiebreaker_consistency(): void
    {
        $tb = new TieBreakerService;
        $rows = [
            ['team_id' => 1, 'seed' => 1, 'won' => 2, 'chicas_won' => 4, 'chicas_lost' => 3, 'points_diff' => 10, 'points_for' => 160],
            ['team_id' => 2, 'seed' => 2, 'won' => 2, 'chicas_won' => 5, 'chicas_lost' => 2, 'points_diff' => 18, 'points_for' => 180],
            ['team_id' => 3, 'seed' => 3, 'won' => 2, 'chicas_won' => 4, 'chicas_lost' => 3, 'points_diff' => 14, 'points_for' => 170],
        ];

        $sorted = $tb->sortRows($rows, collect(), ['wins', 'chica_diff', 'point_diff', 'points_for']);
        $this->assertSame([2, 3, 1], array_column($sorted, 'team_id'));
    }
}
