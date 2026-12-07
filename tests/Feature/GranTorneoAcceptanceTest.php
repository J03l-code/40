<?php

namespace Tests\Feature;

use App\Enums\MatchStatus;
use App\Enums\ScoreEventType;
use App\Enums\TableStatus;
use App\Enums\TournamentStatus;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use App\Services\Scoring\ScoringService;
use App\Services\Tournament\BracketEditorService;
use App\Services\Tournament\TournamentRecoveryService;
use App\Services\Tournament\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GranTorneoAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_30_step_gran_torneo_de_cuarenta_acceptance_scenario(): void
    {
        // 1-2. Register & login
        $resp = $this->post('/registrarse', [
            'name' => 'Joel Organizador',
            'email' => 'joel@b40.ec',
            'password' => 'Cuarenta2026',
            'password_confirmation' => 'Cuarenta2026',
            'terms' => '1',
        ]);
        $resp->assertRedirect(route('dashboard'));
        $organizer = User::query()->where('email', 'joel@b40.ec')->firstOrFail();

        // 3-7. Create "Gran Torneo de Cuarenta", 7 pairs, 2 tables, 2 decks, Single Elimination (best of 1 chica for crisp play-through)
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);
        $tournament = $tService->createTournament([
            'name' => 'Gran Torneo de Cuarenta',
            'venue' => 'Quito Centro',
            'tables_count' => 2,
            'decks_count' => 2,
            'rules' => ['best_of' => 1],
        ], $organizer)['tournament'];

        $t1 = $tService->addTeam($tournament, 'ALY', 'Jorgito', null, null, $organizer)['team'];
        $t2 = $tService->addTeam($tournament, 'Elenita', 'Washito', null, null, $organizer)['team'];
        $t3 = $tService->addTeam($tournament, 'Katita', 'Huguito', null, null, $organizer)['team'];
        $t4 = $tService->addTeam($tournament, 'Joseph', 'Emi', null, null, $organizer)['team'];
        $t5 = $tService->addTeam($tournament, 'Carlos', 'Sofía', null, null, $organizer)['team'];
        $t6 = $tService->addTeam($tournament, 'Mateo', 'Lucía', null, null, $organizer)['team'];
        $t7 = $tService->addTeam($tournament, 'Diego', 'Camila', null, null, $organizer)['team'];

        $tService->startTournament($tournament, $organizer, 'GRAN-40-SEED');
        $tournament->refresh();

        $this->assertCount(3, $tournament->matches()->whereHas('round', fn ($q) => $q->where('round_number', 1))->where('is_bye', false)->get());
        $this->assertCount(1, $tournament->matches()->where('is_bye', true)->get());

        // 8. Lock 2 pre-started physical matches on Mesa 1 and Mesa 2 and reorganize remaining 3 pairs
        $tables = $tournament->tables()->orderBy('table_number')->get();
        $mesa1 = $tables[0];
        $mesa2 = $tables[1];

        /** @var BracketEditorService $editor */
        $editor = app(BracketEditorService::class);
        $reorg = $editor->applyLockedReorganization($tournament, [
            ['team_a_id' => $t1->id, 'team_b_id' => $t2->id, 'table_id' => $mesa1->id, 'mark_in_play' => true],
            ['team_a_id' => $t3->id, 'team_b_id' => $t4->id, 'table_id' => $mesa2->id, 'mark_in_play' => true],
        ], $organizer);

        $this->assertCount(2, $reorg['locked_matches']);
        $this->assertCount(1, $reorg['reorganized_matches']);
        $this->assertCount(1, $reorg['bye_teams']);

        $matchMesa1 = $tournament->matches()->where('table_id', $mesa1->id)->firstOrFail();
        $matchMesa2 = $tournament->matches()->where('table_id', $mesa2->id)->firstOrFail();
        $this->assertTrue($matchMesa1->is_locked);
        $this->assertSame($t1->id, $matchMesa1->team_a_id);
        $this->assertSame($t2->id, $matchMesa1->team_b_id);

        // 9-10. Create 2 judge invitations & two separate judges score on Mesa 1 and Mesa 2 simultaneously
        $this->actingAs($organizer)->post(route('invitations.store', $tournament), [
            'role' => 'judge',
            'label' => 'Juez Mesa 1',
            'assigned_table_ids' => [$mesa1->id],
        ])->assertSessionHas('created_invite_url');

        $judge1 = User::factory()->create(['name' => 'Juez Uno']);
        $judge2 = User::factory()->create(['name' => 'Juez Dos']);

        // Accept table-scoped judge roles
        $inv1 = $tournament->invitations()->latest('id')->firstOrFail();
        $this->actingAs($organizer)->post(route('invitations.store', $tournament), [
            'role' => 'judge',
            'label' => 'Juez Mesa 2',
            'assigned_table_ids' => [$mesa2->id],
        ]);
        $inv2 = $tournament->invitations()->latest('id')->firstOrFail();

        $this->actingAs($judge1)->post(route('join.submit'), ['code' => $inv1->short_code]);
        $this->actingAs($judge2)->post(route('join.submit'), ['code' => $inv2->short_code]);

        // Judge 1 cannot score Mesa 2 (table-scoped authorization!)
        $this->actingAs($judge1)->postJson(route('scorer.record', [$tournament, $matchMesa2]), [
            'team_id' => $t3->id,
            'event_type' => 'caida',
            'operation_uuid' => 'unauth-m2',
        ])->assertStatus(403);

        // 11. Judge 1 and Judge 2 score simultaneously on their respective tables
        $this->actingAs($judge1)->postJson(route('scorer.record', [$tournament, $matchMesa1]), [
            'team_id' => $t1->id,
            'event_type' => 'custom_points',
            'custom_points' => 38,
            'operation_uuid' => 'j1-38',
        ])->assertOk();

        $this->actingAs($judge2)->postJson(route('scorer.record', [$tournament, $matchMesa2]), [
            'team_id' => $t3->id,
            'event_type' => 'custom_points',
            'custom_points' => 38,
            'operation_uuid' => 'j2-38',
        ])->assertOk();

        // 12. Spectator checks live updates endpoint + ETag 304
        $liveResp = $this->getJson(route('api.v1.updates', $tournament))->assertOk();
        $etag = $liveResp->headers->get('ETag');
        $this->withHeaders(['If-None-Match' => $etag])->getJson(route('api.v1.updates', $tournament))->assertStatus(304);

        // 13-16. Complete Match 1 on Mesa 1 -> winner advances, Mesa 1 becomes Available!
        $this->actingAs($judge1)->postJson(route('scorer.record', [$tournament, $matchMesa1]), [
            'team_id' => $t1->id,
            'event_type' => 'caida',
            'operation_uuid' => 'j1-win',
        ])->assertOk()->assertJsonPath('match_completed', true);

        $mesa1->refresh();
        $this->assertSame(TableStatus::Available, $mesa1->status);

        // Complete Match 2 on Mesa 2
        $this->actingAs($judge2)->postJson(route('scorer.record', [$tournament, $matchMesa2]), [
            'team_id' => $t3->id,
            'event_type' => 'caida',
            'operation_uuid' => 'j2-win',
        ])->assertOk()->assertJsonPath('match_completed', true);

        // 17-19. Complete remaining R1 match, Semifinals, and Final as organizer
        /** @var ScoringService $scoring */
        $scoring = app(ScoringService::class);
        $safety = 0;
        while ($tournament->fresh()->status !== TournamentStatus::Completed && $safety < 15) {
            $safety++;
            $next = $tournament->matches()
                ->where('is_bye', false)
                ->whereNotNull('team_a_id')
                ->whereNotNull('team_b_id')
                ->whereNotIn('status', [MatchStatus::Completed->value, MatchStatus::Cancelled->value])
                ->orderBy('match_number')
                ->first();

            if (! $next) {
                break;
            }
            $scoring->recordEvent($next, $next->team_a_id, ScoreEventType::CustomPoints, 38, "auto-a-{$next->id}", actor: $organizer);
            $scoring->recordEvent($next->fresh(), $next->team_a_id, ScoreEventType::Caida, null, "auto-win-{$next->id}", actor: $organizer);
        }

        $tournament->refresh();
        $this->assertSame(TournamentStatus::Completed, $tournament->status);
        $this->assertNotNull($tournament->champion_team_id);
        $this->assertNotNull($tournament->runner_up_team_id);

        // 20. Downloads work (CSV, XLSX, PDF, Certificate)
        $this->actingAs($organizer)->get(route('exports.csv', $tournament))->assertOk();
        $this->actingAs($organizer)->get(route('exports.xlsx', $tournament))->assertOk();
        $this->actingAs($organizer)->get(route('exports.pdf', $tournament))->assertOk();
        $this->actingAs($organizer)->get(route('exports.certificate', [$tournament, 'champion']))->assertOk();

        // 21-23. Logout and log back in -> state intact
        $this->actingAs($organizer)->post(route('logout'));
        $this->post('/iniciar-sesion', ['email' => 'joel@b40.ec', 'password' => 'Cuarenta2026'])->assertRedirect(route('dashboard'));
        $this->get(route('tournaments.champion', $tournament))->assertOk()->assertSee($tournament->championTeam->name);

        // 24-26. Second user creates independent 12-team tournament & IDOR protection verified
        $otherUser = User::factory()->create();
        $otherT = $tService->createTournament(['name' => 'Torneo 12 Parejas'], $otherUser)['tournament'];
        for ($i = 1; $i <= 12; $i++) {
            $tService->addTeam($otherT, "J{$i}A", "J{$i}B", null, null, $otherUser);
        }
        $tService->startTournament($otherT, $otherUser, 'SEED-12');
        $this->assertCount(11, $otherT->matches()->where('is_bye', false)->get());

        // Cross-tenant IDOR check: $otherUser cannot mutate $tournament
        $this->actingAs($otherUser)->post(route('teams.store', $tournament), [
            'player_1' => 'Intruso 1',
            'player_2' => 'Intruso 2',
        ])->assertStatus(403);

        // Cross-tournament match IDOR check: cannot score $otherT's match via $tournament URL
        $otherMatch = $otherT->matches()->firstOrFail();
        $this->actingAs($organizer)->postJson(route('scorer.record', [$tournament, $otherMatch]), [
            'team_id' => $t1->id,
            'event_type' => 'caida',
            'operation_uuid' => 'idor-test',
        ])->assertStatus(404);

        // 28-30. Result correction + Snapshot backup & restore verification
        $finalMatch = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('status', MatchStatus::Completed->value)
            ->orderByDesc('match_number')
            ->firstOrFail();
        $origWinner = $finalMatch->winner_team_id;
        $altWinner = $finalMatch->team_a_id === $origWinner ? $finalMatch->team_b_id : $finalMatch->team_a_id;

        /** @var TournamentRecoveryService $recovery */
        $recovery = app(TournamentRecoveryService::class);
        $snap = $recovery->createSnapshot($tournament, 'before_correction_test', $organizer);
        $this->assertTrue($recovery->verifySnapshot($snap));

        $scoring->correctCompletedMatchResult($finalMatch, $altWinner, 0, 1, 'Error de mesa en final', $organizer);
        $this->assertSame($altWinner, $tournament->fresh()->champion_team_id);

        // Restore snapshot -> reverts champion back cleanly!
        $recovery->restoreSnapshot($tournament->fresh(), $snap, $organizer);
        $this->assertSame($origWinner, $tournament->fresh()->champion_team_id);
    }
}
