<?php

namespace App\Services\Scoring;

use App\Enums\MatchStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\MatchConfirmation;
use App\Models\MatchDependency;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentRound;
use App\Models\TournamentStage;
use App\Models\TournamentStanding;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationService;
use App\Services\Standings\StandingsService;
use App\Services\Tournament\Engines\SwissTournamentEngine;
use App\Services\Tournament\MatchScheduler;
use Illuminate\Support\Facades\DB;

class MatchResultService
{
    public function __construct(
        private readonly MatchScheduler $scheduler,
        private readonly StandingsService $standings,
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function finalizeMatch(
        TournamentMatch $match,
        int $winnerTeamId,
        ?User $actor = null,
        bool $isWalkover = false,
        bool $bypassConfirmation = false,
    ): TournamentMatch {
        return DB::transaction(function () use ($match, $winnerTeamId, $actor, $isWalkover, $bypassConfirmation): TournamentMatch {
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);
            $tournament = Tournament::query()->lockForUpdate()->findOrFail($lockedMatch->tournament_id);
            $rule = $tournament->activeRule;

            $loserTeamId = $lockedMatch->team_a_id === $winnerTeamId
                ? $lockedMatch->team_b_id
                : $lockedMatch->team_a_id;

            if ($rule?->require_confirmation && ! $bypassConfirmation && $lockedMatch->status !== MatchStatus::AwaitingConfirmation) {
                $lockedMatch->update([
                    'winner_team_id' => $winnerTeamId,
                    'loser_team_id' => $loserTeamId,
                    'status' => MatchStatus::AwaitingConfirmation,
                    'is_walkover' => $isWalkover,
                    'version' => $lockedMatch->version + 1,
                ]);
                $tournament->bumpVersion();

                return $lockedMatch->fresh();
            }

            $lockedMatch->update([
                'winner_team_id' => $winnerTeamId,
                'loser_team_id' => $loserTeamId,
                'status' => MatchStatus::Completed,
                'is_walkover' => $isWalkover,
                'completed_at' => $lockedMatch->completed_at ?? now()->utc(),
                'version' => $lockedMatch->version + 1,
            ]);

            if ($actor !== null) {
                MatchConfirmation::query()->create([
                    'tournament_id' => $tournament->id,
                    'match_id' => $lockedMatch->id,
                    'confirmed_by_user_id' => $actor->id,
                    'role' => 'organizer',
                    'status' => 'confirmed',
                    'confirmed_at' => now()->utc(),
                ]);
            }

            // Release table immediately
            $this->scheduler->releaseTable($tournament, $lockedMatch);

            // Advance winner / loser along bracket dependencies
            $this->propagateBracketDependencies($tournament, $lockedMatch);

            // Handle Double Elimination Grand Final Reset logic
            if ($tournament->format === TournamentFormat::DoubleElimination) {
                $this->handleDoubleEliminationGrandFinal($tournament, $lockedMatch);
            }

            // Recalculate standings
            $this->standings->recalculateForTournament($tournament);

            // Check round / stage / group-to-knockout transitions
            $this->checkRoundAndStageProgression($tournament, $lockedMatch, $actor);

            // Check if entire tournament is complete (all mandatory matches done)
            $this->evaluateTournamentCompletion($tournament, $actor);

            $tournament->bumpVersion();

            $this->audit->log(
                action: 'match_completed',
                tournament: $tournament,
                actor: $actor,
                subjectType: TournamentMatch::class,
                subjectId: $lockedMatch->id,
                newValues: [
                    'winner_team_id' => $winnerTeamId,
                    'loser_team_id' => $loserTeamId,
                    'chicas' => "{$lockedMatch->team_a_chicas}-{$lockedMatch->team_b_chicas}",
                ],
            );

            $this->notifications->notifyTournamentMembers(
                tournament: $tournament,
                type: 'match_completed',
                title: "Resultado confirmado · Partida #{$lockedMatch->match_number}",
                body: "Ganador definido ({$lockedMatch->team_a_chicas} - {$lockedMatch->team_b_chicas} chicas).",
                data: ['match_id' => $lockedMatch->id, 'winner_team_id' => $winnerTeamId],
            );

            return $lockedMatch->fresh(['teamA', 'teamB', 'winner', 'loser', 'table']);
        });
    }

    private function propagateBracketDependencies(Tournament $tournament, TournamentMatch $completedMatch): void
    {
        $deps = MatchDependency::query()
            ->where('tournament_id', $tournament->id)
            ->where('source_match_id', $completedMatch->id)
            ->get();

        foreach ($deps as $dep) {
            $teamId = $dep->outcome_type === 'loser'
                ? $completedMatch->loser_team_id
                : $completedMatch->winner_team_id;

            if ($teamId === null) {
                continue;
            }

            $target = TournamentMatch::query()->lockForUpdate()->find($dep->target_match_id);
            if (! $target) {
                continue;
            }

            $col = $dep->target_slot === 'team_b' ? 'team_b_id' : 'team_a_id';
            $target->update([
                $col => $teamId,
                'version' => $target->version + 1,
            ]);

            $target->refresh();
            if ($target->team_a_id !== null && $target->team_b_id !== null && $target->status === MatchStatus::Pending) {
                $target->update(['status' => MatchStatus::Scheduled]);
            }
        }
    }

    private function handleDoubleEliminationGrandFinal(Tournament $tournament, TournamentMatch $completedMatch): void
    {
        if ($completedMatch->bracket_side !== 'grand_final') {
            return;
        }

        $resetMatch = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('bracket_side', 'grand_final')
            ->where('id', '>', $completedMatch->id)
            ->orderBy('match_number')
            ->lockForUpdate()
            ->first();

        if (! $resetMatch) {
            return;
        }

        // In gf_1, team_a is the unbeaten Winners Bracket Champion, team_b is the Losers Bracket Champion.
        if ($completedMatch->winner_team_id === $completedMatch->team_a_id) {
            // WB Champion stayed unbeaten -> no reset needed! Cancel reset match cleanly.
            $resetMatch->update([
                'status' => MatchStatus::Cancelled,
                'notes' => 'No se requirió reinicio: el campeón de ganadores ganó la Gran Final invicto.',
                'version' => $resetMatch->version + 1,
            ]);
        } else {
            // LB Champion won gf_1 -> WB Champion now has 1 loss; trigger conditional reset match!
            $resetMatch->update([
                'team_a_id' => $completedMatch->team_a_id,
                'team_b_id' => $completedMatch->team_b_id,
                'status' => MatchStatus::Scheduled,
                'notes' => 'Reinicio activado: ambas parejas acumulan 1 derrota.',
                'version' => $resetMatch->version + 1,
            ]);
        }
    }

    private function checkRoundAndStageProgression(Tournament $tournament, TournamentMatch $completedMatch, ?User $actor): void
    {
        $round = TournamentRound::query()->find($completedMatch->round_id);
        if ($round) {
            $pendingInRound = TournamentMatch::query()
                ->where('round_id', $round->id)
                ->where('is_bye', false)
                ->whereNotIn('status', [MatchStatus::Completed->value, MatchStatus::Cancelled->value])
                ->exists();

            if (! $pendingInRound) {
                $round->update(['status' => 'completed']);
            }
        }

        // Check if current stage is complete
        $stage = TournamentStage::query()->find($completedMatch->stage_id);
        if (! $stage) {
            return;
        }

        $pendingInStage = TournamentMatch::query()
            ->where('stage_id', $stage->id)
            ->where('is_bye', false)
            ->whereNotIn('status', [MatchStatus::Completed->value, MatchStatus::Cancelled->value])
            ->exists();

        if ($pendingInStage) {
            return;
        }

        // Swiss: generate next Swiss round automatically if configured rounds remain!
        if ($tournament->format === TournamentFormat::Swiss && $stage->stage_type === 'swiss') {
            $maxRounds = (int) ($tournament->format_config['swiss_rounds'] ?? 3);
            $currentRoundNum = (int) $tournament->rounds()->where('stage_id', $stage->id)->max('round_number');

            if ($currentRoundNum < $maxRounds) {
                $this->generateNextSwissRound($tournament, $stage, $currentRoundNum + 1, $actor);

                return;
            }
        }

        $stage->update(['status' => 'completed']);

        // Group Stage -> Populate Knockout Stage automatically
        if ($stage->stage_type === 'groups') {
            $this->populateKnockoutFromGroups($tournament, $stage, $actor);
        }
    }

    public function generateNextSwissRound(Tournament $tournament, TournamentStage $stage, int $nextRoundNumber, ?User $actor = null): void
    {
        $standings = TournamentStanding::query()
            ->where('tournament_id', $tournament->id)
            ->where('stage_id', $stage->id)
            ->orderBy('position')
            ->get();

        $orderedTeamIds = $standings->pluck('team_id')->all();
        $scores = $standings->pluck('won', 'team_id')->all();
        $byeCounts = $standings->pluck('byes', 'team_id')->all();

        $playedMatrix = [];
        $prevMatches = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('stage_id', $stage->id)
            ->where('is_bye', false)
            ->get();

        foreach ($prevMatches as $pm) {
            if ($pm->team_a_id && $pm->team_b_id) {
                $playedMatrix[$pm->team_a_id][$pm->team_b_id] = true;
                $playedMatrix[$pm->team_b_id][$pm->team_a_id] = true;
            }
        }

        $swissEngine = new SwissTournamentEngine;
        $solution = $swissEngine->solveNextRoundPairings($orderedTeamIds, $playedMatrix, $byeCounts, $scores);

        $round = TournamentRound::query()->create([
            'tournament_id' => $tournament->id,
            'stage_id' => $stage->id,
            'round_number' => $nextRoundNumber,
            'name' => "Ronda Suiza {$nextRoundNumber}",
            'bracket_side' => 'main',
            'status' => 'in_progress',
        ]);

        $rule = $tournament->activeRule;
        $phaseCfg = $rule ? $rule->chicasForPhase('swiss') : ['chicas_to_win' => 2, 'best_of' => 3];
        $matchNumber = (int) ($tournament->matches()->max('match_number') ?? 0) + 1;
        $pos = 1;

        if ($solution['bye_team_id'] !== null) {
            TournamentMatch::query()->create([
                'tournament_id' => $tournament->id,
                'stage_id' => $stage->id,
                'round_id' => $round->id,
                'match_number' => $matchNumber++,
                'bracket_position' => $pos++,
                'bracket_side' => 'main',
                'team_a_id' => $solution['bye_team_id'],
                'team_b_id' => null,
                'winner_team_id' => $solution['bye_team_id'],
                'chicas_to_win' => $phaseCfg['chicas_to_win'],
                'best_of' => $phaseCfg['best_of'],
                'is_bye' => true,
                'status' => MatchStatus::Bye,
                'notes' => 'Descanso suizo rotativo.',
            ]);
        }

        foreach ($solution['pairs'] as $idx => [$teamA, $teamB]) {
            $note = $solution['rematch_exceptions'][$idx] ?? null;
            TournamentMatch::query()->create([
                'tournament_id' => $tournament->id,
                'stage_id' => $stage->id,
                'round_id' => $round->id,
                'match_number' => $matchNumber++,
                'bracket_position' => $pos++,
                'bracket_side' => 'main',
                'team_a_id' => $teamA,
                'team_b_id' => $teamB,
                'chicas_to_win' => $phaseCfg['chicas_to_win'],
                'best_of' => $phaseCfg['best_of'],
                'is_bye' => false,
                'status' => MatchStatus::Scheduled,
                'notes' => $note,
            ]);
        }

        $this->standings->recalculateForTournament($tournament);
        $this->audit->log(
            action: 'swiss_round_generated',
            tournament: $tournament,
            actor: $actor,
            newValues: ['round_number' => $nextRoundNumber, 'exceptions' => $solution['rematch_exceptions']],
        );
    }

    private function populateKnockoutFromGroups(Tournament $tournament, TournamentStage $groupStage, ?User $actor): void
    {
        $koStage = TournamentStage::query()
            ->where('tournament_id', $tournament->id)
            ->where('sequence', '>', $groupStage->sequence)
            ->orderBy('sequence')
            ->first();

        if (! $koStage) {
            return;
        }

        $groups = $groupStage->groups()->orderBy('sequence')->get();
        $config = $tournament->format_config ?? [];
        $perGroup = max(1, (int) ($config['qualifiers_per_group'] ?? 2));
        $bestRunners = max(0, (int) ($config['best_runners_up'] ?? 0));
        $bestThirds = max(0, (int) ($config['best_thirds'] ?? 0));

        // Collect direct qualifiers per group
        $topSeeds = [];
        $secondSeeds = [];
        foreach ($groups as $g) {
            $standings = TournamentStanding::query()
                ->where('group_id', $g->id)
                ->orderBy('position')
                ->take($perGroup)
                ->get();

            if (isset($standings[0])) {
                $topSeeds[] = $standings[0]->team_id;
            }
            for ($k = 1; $k < $perGroup; $k++) {
                if (isset($standings[$k])) {
                    $secondSeeds[] = $standings[$k]->team_id;
                }
            }
        }

        $groupIds = $groups->pluck('id')->all();
        if ($bestRunners > 0) {
            $extra2 = array_slice($this->standings->normalizedCrossGroupRanking($tournament, $groupIds, 2), 0, $bestRunners);
            foreach ($extra2 as $st) {
                if (! in_array($st->team_id, $secondSeeds, true)) {
                    $secondSeeds[] = $st->team_id;
                }
            }
        }
        if ($bestThirds > 0) {
            $extra3 = array_slice($this->standings->normalizedCrossGroupRanking($tournament, $groupIds, 3), 0, $bestThirds);
            foreach ($extra3 as $st) {
                $secondSeeds[] = $st->team_id;
            }
        }

        // Cross-seed A1 vs B2, B1 vs A2 (reverse secondSeeds) so same-group teams don't meet in round 1
        $secondSeeds = array_reverse($secondSeeds);
        $qualifiers = [];
        $maxLen = max(count($topSeeds), count($secondSeeds));
        for ($i = 0; $i < $maxLen; $i++) {
            if (isset($topSeeds[$i])) {
                $qualifiers[] = $topSeeds[$i];
            }
            if (isset($secondSeeds[$i])) {
                $qualifiers[] = $secondSeeds[$i];
            }
        }

        $koR1Matches = TournamentMatch::query()
            ->where('stage_id', $koStage->id)
            ->whereHas('round', fn ($q) => $q->where('round_number', 1))
            ->orderBy('bracket_position')
            ->get();

        $cursor = 0;
        foreach ($koR1Matches as $m) {
            $tA = $qualifiers[$cursor++] ?? null;
            $tB = $m->is_bye ? null : ($qualifiers[$cursor++] ?? null);

            $m->update([
                'team_a_id' => $tA,
                'team_b_id' => $tB,
                'winner_team_id' => $m->is_bye ? $tA : null,
                'status' => $m->is_bye ? MatchStatus::Bye : ($tA && $tB ? MatchStatus::Scheduled : MatchStatus::Pending),
                'version' => $m->version + 1,
            ]);

            if ($m->is_bye && $tA !== null) {
                $this->propagateBracketDependencies($tournament, $m->fresh());
            }
        }

        $koStage->update(['status' => 'in_progress']);
        $this->audit->log(
            action: 'knockout_populated_from_groups',
            tournament: $tournament,
            actor: $actor,
            newValues: ['qualifiers' => $qualifiers],
        );
    }

    public function evaluateTournamentCompletion(Tournament $tournament, ?User $actor = null): void
    {
        $remaining = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('is_bye', false)
            ->whereNotIn('status', [MatchStatus::Completed->value, MatchStatus::Cancelled->value])
            ->exists();

        if ($remaining) {
            return;
        }

        $championId = null;
        $runnerUpId = null;
        $thirdPlaceId = null;

        if (in_array($tournament->format, [TournamentFormat::SingleElimination, TournamentFormat::DoubleElimination, TournamentFormat::GroupStage], true)) {
            $finalMatch = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->whereIn('bracket_side', ['main', 'grand_final'])
                ->where('status', MatchStatus::Completed->value)
                ->orderByDesc('round_id')
                ->orderByDesc('match_number')
                ->first();

            $championId = $finalMatch?->winner_team_id;
            $runnerUpId = $finalMatch?->loser_team_id;

            $thirdMatch = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->where('bracket_side', 'third_place')
                ->where('status', MatchStatus::Completed->value)
                ->first();

            $thirdPlaceId = $thirdMatch?->winner_team_id;
        } else {
            // Round Robin / Swiss: determined by official final standings!
            $standings = TournamentStanding::query()
                ->where('tournament_id', $tournament->id)
                ->orderBy('position')
                ->take(3)
                ->get();

            $championId = $standings[0]->team_id ?? null;
            $runnerUpId = $standings[1]->team_id ?? null;
            $thirdPlaceId = $standings[2]->team_id ?? null;
        }

        $tournament->update([
            'status' => TournamentStatus::Completed,
            'completed_at' => $tournament->completed_at ?? now()->utc(),
            'champion_team_id' => $championId,
            'runner_up_team_id' => $runnerUpId,
            'third_place_team_id' => $thirdPlaceId,
        ]);

        if ($championId !== null) {
            Team::query()->where('id', $championId)->update(['status' => 'champion']);
        }

        $this->notifications->notifyTournamentMembers(
            tournament: $tournament,
            type: 'tournament_completed',
            title: "¡Campeonato finalizado: {$tournament->name}!",
            body: 'Se ha determinado oficialmente al campeón del torneo.',
            data: ['champion_team_id' => $championId, 'runner_up_team_id' => $runnerUpId],
        );

        $this->audit->log(
            action: 'tournament_completed',
            tournament: $tournament,
            actor: $actor,
            subjectType: Tournament::class,
            subjectId: $tournament->id,
            newValues: ['champion_team_id' => $championId, 'runner_up_team_id' => $runnerUpId, 'third_place_team_id' => $thirdPlaceId],
        );
    }
}
