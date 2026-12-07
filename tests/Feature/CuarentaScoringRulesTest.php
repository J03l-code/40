<?php

namespace Tests\Feature;

use App\Enums\MatchStatus;
use App\Enums\ScoreEventType;
use App\Enums\TournamentFormat;
use App\Exceptions\ScoringConflictException;
use App\Models\User;
use App\Services\Scoring\ScoringService;
use App\Services\Tournament\MatchScheduler;
use App\Services\Tournament\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CuarentaScoringRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cuarenta_rules_30_38_overflow_zapatero_and_chicas(): void
    {
        $owner = User::factory()->create();
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);
        /** @var ScoringService $scoring */
        $scoring = app(ScoringService::class);

        $created = $tService->createTournament([
            'name' => 'Prueba Reglas 40',
            'format' => TournamentFormat::SingleElimination,
            'tables_count' => 1,
            'decks_count' => 1,
            'rules' => [
                'best_of' => 3,
                'caida_y_limpia_points' => 4,
                'rule_38_only_caida' => true,
                'ronda_disabled_from_points' => 30,
                'allow_overflow_from_36' => true,
                'zapatero_enabled' => true,
            ],
        ], $owner);

        $tournament = $created['tournament'];
        $tA = $tService->addTeam($tournament, 'Ana', 'Luis', null, null, $owner)['team'];
        $tB = $tService->addTeam($tournament, 'Pedro', 'Rosa', null, null, $owner)['team'];
        $tService->startTournament($tournament, $owner, 'RULES-SEED');

        $match = $tournament->matches()->firstOrFail();

        // Advance Team A to 30 using quick custom points + Ronda check
        $scoring->recordEvent($match, $tA->id, ScoreEventType::CustomPoints, 30, 'op-1', actor: $owner);

        // Rule of 30: Ronda must fail at 30+
        $blocked30 = false;
        try {
            $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::Ronda, null, 'op-ronda-30', actor: $owner);
        } catch (InvalidArgumentException) {
            $blocked30 = true;
        }
        $this->assertTrue($blocked30, 'Ronda must be blocked at >= 30 points');

        // Advance Team A to 38 (30 + 6 carton + 2 limpia)
        $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::Carton, null, 'op-2', actor: $owner, metadata: ['cards_count' => 20]);
        $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::Limpia, null, 'op-3', actor: $owner);

        // Rule of 38: Limpia cannot close from 38
        $blocked38 = false;
        try {
            $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::Limpia, null, 'op-limpia-38', actor: $owner);
        } catch (InvalidArgumentException) {
            $blocked38 = true;
        }
        $this->assertTrue($blocked38, 'Limpia must be blocked at 38 points');

        // Caida closes Chica 1 at 40 and records Zapatero (Team B has 0)!
        $res1 = $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::Caida, null, 'op-4', actor: $owner);
        $this->assertTrue($res1['chica_closed']);
        $this->assertFalse($res1['match_completed']);
        $this->assertSame(1, $res1['match']->team_a_chicas);
        $this->assertTrue($res1['match']->games()->where('game_number', 1)->firstOrFail()->is_zapatero);

        // Chica 2: Team A reaches 36 and does Caida y Limpia (+4) -> closes cleanly at 40 and wins Best-of-3 (2-0)!
        $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::CustomPoints, 36, 'op-5', actor: $owner);
        $res2 = $scoring->recordEvent($match->fresh(), $tA->id, ScoreEventType::CaidaYLimpia, null, 'op-6', actor: $owner);

        $this->assertTrue($res2['chica_closed']);
        $this->assertTrue($res2['match_completed']);
        $this->assertSame(MatchStatus::Completed, $res2['match']->status);
        $this->assertSame($tA->id, $res2['match']->winner_team_id);
        $this->assertSame(2, $res2['match']->team_a_chicas);
    }

    public function test_idempotency_undo_and_optimistic_concurrency_conflict(): void
    {
        $owner = User::factory()->create();
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);
        /** @var ScoringService $scoring */
        $scoring = app(ScoringService::class);

        $tournament = $tService->createTournament([
            'name' => 'Concurrencia 40',
            'format' => TournamentFormat::SingleElimination,
        ], $owner)['tournament'];
        $tA = $tService->addTeam($tournament, 'A1', 'A2', null, null, $owner)['team'];
        $tB = $tService->addTeam($tournament, 'B1', 'B2', null, null, $owner)['team'];
        $tService->startTournament($tournament, $owner, 'CONC-SEED');
        $match = $tournament->matches()->firstOrFail();
        $teamAId = $match->team_a_id;
        $teamBId = $match->team_b_id;

        // First score with op-uuid-123
        $r1 = $scoring->recordEvent($match, $teamAId, ScoreEventType::Caida, null, 'op-uuid-123', expectedVersion: $match->version, actor: $owner);
        $this->assertFalse($r1['idempotent_replay']);

        // Idempotent replay with same op-uuid-123 does NOT add another 2 points
        $r2 = $scoring->recordEvent($match->fresh(), $teamAId, ScoreEventType::Caida, null, 'op-uuid-123', expectedVersion: 1, actor: $owner);
        $this->assertTrue($r2['idempotent_replay']);
        $this->assertSame(2, $r2['match']->games()->where('status', 'in_progress')->firstOrFail()->team_a_points);

        // Undo last event reverses the 2 points cleanly
        $undo = $scoring->undoLastEvent($match->fresh(), $owner, 'Corrección rápida');
        $this->assertSame(0, $undo['match']->games()->where('status', 'in_progress')->firstOrFail()->team_a_points);

        // Stale version triggers ScoringConflictException (409)
        $this->expectException(ScoringConflictException::class);
        $scoring->recordEvent($match->fresh(), $teamBId, ScoreEventType::Limpia, null, 'op-uuid-999', expectedVersion: 1, actor: $owner);
    }

    public function test_final_score_one_step_completes_match_and_frees_table(): void
    {
        $owner = User::factory()->create();
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);

        $tournament = $tService->createTournament([
            'name' => 'Marcador Final Rápido',
            'format' => TournamentFormat::SingleElimination,
        ], $owner)['tournament'];

        $tService->addTeam($tournament, 'Juan', 'Joel', 'JJ', null, $owner);
        $tService->addTeam($tournament, 'Ruth', 'Rebeca', 'RR', null, $owner);
        $tService->startTournament($tournament, $owner, 'FINAL-SCORE-SEED');

        $match = $tournament->matches()->firstOrFail();

        $this->actingAs($owner)->post(route('scorer.final', [$tournament, $match]), [
            'winner_team_id' => $match->team_a_id,
            'team_a_points' => 40,
            'team_b_points' => 24,
            'team_a_chicas' => 2,
            'team_b_chicas' => 0,
            'finalize_full_match' => '1',
        ])->assertRedirect(route('tournaments.show', $tournament));

        $match->refresh();
        $this->assertSame(MatchStatus::Completed, $match->status);
        $this->assertSame($match->team_a_id, $match->winner_team_id);
        $this->assertSame(2, $match->team_a_chicas);
    }

    public function test_quick_winner_auto_assigns_next_match_to_freed_table(): void
    {
        $owner = User::factory()->create();
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);

        $tournament = $tService->createTournament([
            'name' => 'Auto Siguiente Mesa',
            'format' => TournamentFormat::RoundRobin,
            'tables_count' => 1,
            'decks_count' => 1,
        ], $owner)['tournament'];

        for ($i = 1; $i <= 4; $i++) {
            $tService->addTeam($tournament, "P{$i}A", "P{$i}B", null, null, $owner);
        }
        $tService->startTournament($tournament, $owner, 'AUTO-NEXT');
        app(MatchScheduler::class)->autoAssignAvailableTables($tournament, $owner, markInPlay: true);

        $firstInPlay = $tournament->matches()->where('status', MatchStatus::InProgress->value)->firstOrFail();

        $this->actingAs($owner)->post(route('scorer.quick-winner', [$tournament, $firstInPlay]), [
            'winner_team_id' => $firstInPlay->team_a_id,
        ])->assertRedirect(route('tournaments.show', $tournament));

        $this->assertSame(MatchStatus::Completed, $firstInPlay->fresh()->status);
        $this->assertSame(1, $tournament->matches()->where('status', MatchStatus::InProgress->value)->count());
    }
}
