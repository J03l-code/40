<?php

namespace Tests\Feature;

use App\Enums\MatchStatus;
use App\Enums\ScoreEventType;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Scoring\ScoringService;
use App\Services\Tournament\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllFormatsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_round_robin_swiss_group_stage_and_double_elimination_end_to_end(): void
    {
        $owner = User::factory()->create();
        /** @var TournamentService $tService */
        $tService = app(TournamentService::class);

        // 1. Round Robin (5 teams, 10 real matches, champion decided by standings)
        $rr = $this->createAndRunFormat($tService, $owner, 'Liga 5', TournamentFormat::RoundRobin, 5, ['round_robin_legs' => 1]);
        $this->assertSame(TournamentStatus::Completed, $rr->status);
        $this->assertCount(10, $rr->matches()->where('is_bye', false)->get());
        $this->assertNotNull($rr->champion_team_id);

        // 2. Swiss (7 teams, 3 rounds -> generates round 2 and round 3 dynamically!)
        $sw = $this->createAndRunFormat($tService, $owner, 'Suizo 7', TournamentFormat::Swiss, 7, ['swiss_rounds' => 3]);
        $this->assertSame(TournamentStatus::Completed, $sw->status);
        $this->assertSame(3, $sw->rounds()->count());
        $this->assertNotNull($sw->champion_team_id);

        // 3. Group Stage + Knockout (7 teams -> groups of 4 and 3 -> normalized standings -> KO -> champion)
        $gs = $this->createAndRunFormat($tService, $owner, 'Grupos 7', TournamentFormat::GroupStage, 7, [
            'group_count' => 2,
            'qualifiers_per_group' => 2,
        ]);
        $this->assertSame(TournamentStatus::Completed, $gs->status);
        $this->assertNotNull($gs->champion_team_id);

        // 4. Double Elimination (5 teams non-power-of-2, including Grand Final Reset trigger!)
        $de = $tService->createTournament([
            'name' => 'Doble Elim 5',
            'format' => TournamentFormat::DoubleElimination,
            'format_config' => ['double_elim_grand_final_reset' => true],
            'rules' => ['best_of' => 1],
        ], $owner)['tournament'];
        for ($i = 1; $i <= 5; $i++) {
            $tService->addTeam($de, "DE{$i}A", "DE{$i}B", null, null, $owner);
        }
        $tService->startTournament($de, $owner, 'DE-5-SEED');

        /** @var ScoringService $scoring */
        $scoring = app(ScoringService::class);
        $guard = 0;
        while ($de->fresh()->status !== TournamentStatus::Completed && $guard < 30) {
            $guard++;
            $m = $de->matches()
                ->where('is_bye', false)
                ->whereNotNull('team_a_id')
                ->whereNotNull('team_b_id')
                ->whereNotIn('status', [MatchStatus::Completed->value, MatchStatus::Cancelled->value])
                ->orderBy('match_number')
                ->first();
            if (! $m) {
                break;
            }
            // Force LB champion (team_b) to win gf_1 so Reset triggers!
            $winnerId = ($m->bracket_side === 'grand_final' && $m->round->round_number === 1)
                ? $m->team_b_id
                : $m->team_a_id;

            $scoring->recordEvent($m, $winnerId, ScoreEventType::CustomPoints, 38, "de-a-{$m->id}-{$guard}", actor: $owner);
            $scoring->recordEvent($m->fresh(), $winnerId, ScoreEventType::Caida, null, "de-w-{$m->id}-{$guard}", actor: $owner);
        }

        $de->refresh();
        $this->assertSame(TournamentStatus::Completed, $de->status);
        $this->assertNotNull($de->champion_team_id);
        $this->assertSame(2, $de->matches()->where('bracket_side', 'grand_final')->where('status', MatchStatus::Completed->value)->count());
    }

    private function createAndRunFormat(
        TournamentService $tService,
        User $owner,
        string $name,
        TournamentFormat $format,
        int $teamsCount,
        array $formatConfig,
    ): Tournament {
        $t = $tService->createTournament([
            'name' => $name,
            'format' => $format,
            'format_config' => $formatConfig,
            'rules' => ['best_of' => 1],
        ], $owner)['tournament'];

        for ($i = 1; $i <= $teamsCount; $i++) {
            $tService->addTeam($t, "P{$i}A", "P{$i}B", null, null, $owner);
        }

        $tService->startTournament($t, $owner, 'FMT-'.$teamsCount);

        /** @var ScoringService $scoring */
        $scoring = app(ScoringService::class);
        $guard = 0;
        while ($t->fresh()->status !== TournamentStatus::Completed && $guard < 40) {
            $guard++;
            $m = $t->matches()
                ->where('is_bye', false)
                ->whereNotNull('team_a_id')
                ->whereNotNull('team_b_id')
                ->whereNotIn('status', [MatchStatus::Completed->value, MatchStatus::Cancelled->value])
                ->orderBy('match_number')
                ->first();
            if (! $m) {
                break;
            }
            $scoring->recordEvent($m, $m->team_a_id, ScoreEventType::CustomPoints, 38, "fmt-{$t->id}-{$m->id}-a", actor: $owner);
            $scoring->recordEvent($m->fresh(), $m->team_a_id, ScoreEventType::Caida, null, "fmt-{$t->id}-{$m->id}-w", actor: $owner);
        }

        return $t->fresh();
    }

    public function test_quick_launch_group_stage_creates_groups_semifinals_third_place_and_final(): void
    {
        $owner = User::factory()->create();
        $pairs = collect(range(1, 6))->map(fn (int $i) => "J{$i}A, J{$i}B")->implode("\n");

        $response = $this->actingAs($owner)->post(route('tournaments.quick-launch'), [
            'name' => 'Torneo Rápido Completo',
            'quick_format' => 'group_stage',
            'tables_count' => 2,
            'best_of' => 3,
            'pairs_text' => $pairs,
        ]);

        $response->assertRedirect();
        $tournament = Tournament::query()->where('name', 'Torneo Rápido Completo')->firstOrFail();

        $this->assertSame(TournamentFormat::GroupStage, $tournament->format);
        $this->assertSame(2, $tournament->stages()->count());
        $this->assertSame(2, $tournament->groups()->count());
        $this->assertTrue($tournament->matches()->where('bracket_side', 'third_place')->exists());
        $this->assertSame(10, $tournament->matches()->where('is_bye', false)->count()); // 3 + 3 group matches + 2 semis + 1 3rd place + 1 final
    }
}
