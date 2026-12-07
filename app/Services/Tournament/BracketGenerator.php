<?php

namespace App\Services\Tournament;

use App\Enums\MatchStatus;
use App\Models\GroupMember;
use App\Models\MatchDependency;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentMatch;
use App\Models\TournamentRound;
use App\Models\TournamentStage;
use App\Models\TournamentStanding;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Tournament\DTO\BracketPlan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BracketGenerator
{
    public function __construct(
        private readonly TournamentFormatService $formatService,
        private readonly AuditService $audit,
        private readonly TournamentRecoveryService $recovery,
    ) {}

    public function preview(Tournament $tournament, ?string $seed = null): BracketPlan
    {
        $teamIds = $tournament->teams()
            ->where('status', 'active')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $engine = $this->formatService->resolveEngine($tournament->format);

        return $engine->generate($teamIds, $tournament->format_config ?? [], $seed ?: $tournament->draw_seed);
    }

    public function persistPlan(Tournament $tournament, BracketPlan $plan, ?User $actor = null, bool $forceReset = false): void
    {
        $hasPlayedOrActive = $tournament->matches()
            ->whereIn('status', [
                MatchStatus::InProgress->value,
                MatchStatus::AwaitingConfirmation->value,
                MatchStatus::Completed->value,
            ])
            ->exists();

        if ($hasPlayedOrActive && ! $forceReset) {
            throw new RuntimeException('No se puede regenerar destructivamente un cuadro que ya tiene enfrentamientos iniciados o finalizados.');
        }

        if ($tournament->matches()->exists()) {
            $this->recovery->createSnapshot($tournament, 'pre_bracket_generation', $actor);
        }

        DB::transaction(function () use ($tournament, $plan, $actor): void {
            // Clear prior unplayed structure cleanly
            MatchDependency::query()->where('tournament_id', $tournament->id)->delete();
            TournamentStanding::query()->where('tournament_id', $tournament->id)->delete();
            TournamentMatch::query()->where('tournament_id', $tournament->id)->delete();
            TournamentRound::query()->where('tournament_id', $tournament->id)->delete();
            TournamentGroup::query()->where('tournament_id', $tournament->id)->delete();
            TournamentStage::query()->where('tournament_id', $tournament->id)->delete();

            // Persist reproducible seed order on teams
            foreach ($plan->seededTeamIds as $idx => $teamId) {
                Team::query()
                    ->where('tournament_id', $tournament->id)
                    ->where('id', $teamId)
                    ->update(['draw_seed_order' => $idx + 1]);
            }

            $rule = $tournament->activeRule;

            /** @var array<string, TournamentStage> $stageModels */
            $stageModels = [];
            foreach ($plan->stages as $pStage) {
                $stageModels[$pStage->code] = TournamentStage::query()->create([
                    'tournament_id' => $tournament->id,
                    'code' => $pStage->code,
                    'name' => $pStage->name,
                    'stage_type' => $pStage->stageType,
                    'sequence' => $pStage->sequence,
                    'status' => $pStage->sequence === 1 ? 'in_progress' : 'pending',
                    'config' => $pStage->config,
                ]);
            }

            /** @var array<string, TournamentGroup> $groupModels */
            $groupModels = [];
            foreach ($plan->groups as $pGroup) {
                $group = TournamentGroup::query()->create([
                    'tournament_id' => $tournament->id,
                    'stage_id' => $stageModels[$pGroup->stageCode]->id,
                    'code' => $pGroup->code,
                    'name' => $pGroup->name,
                    'sequence' => $pGroup->sequence,
                ]);
                $groupModels[$pGroup->code] = $group;

                foreach ($pGroup->teamIds as $seedIdx => $teamId) {
                    GroupMember::query()->create([
                        'group_id' => $group->id,
                        'team_id' => $teamId,
                        'seed' => $seedIdx + 1,
                    ]);
                }
            }

            /** @var array<string, TournamentRound> $roundModels */
            $roundModels = [];
            foreach ($plan->rounds as $pRound) {
                $roundModels[$pRound->key] = TournamentRound::query()->create([
                    'tournament_id' => $tournament->id,
                    'stage_id' => $stageModels[$pRound->stageCode]->id,
                    'group_id' => $pRound->groupCode ? ($groupModels[$pRound->groupCode]->id ?? null) : null,
                    'round_number' => $pRound->roundNumber,
                    'name' => $pRound->name,
                    'bracket_side' => $pRound->bracketSide,
                    'status' => $pRound->roundNumber === 1 ? 'in_progress' : 'pending',
                    'is_locked' => false,
                ]);
            }

            /** @var array<string, TournamentMatch> $matchModels */
            $matchModels = [];
            foreach ($plan->matches as $pMatch) {
                $phaseCfg = $rule
                    ? $rule->chicasForPhase($pMatch->phaseKey)
                    : ['chicas_to_win' => 2, 'best_of' => 3];

                $status = $pMatch->isBye
                    ? MatchStatus::Bye
                    : ($pMatch->teamAId !== null && $pMatch->teamBId !== null ? MatchStatus::Scheduled : MatchStatus::Pending);

                $matchModels[$pMatch->key] = TournamentMatch::query()->create([
                    'tournament_id' => $tournament->id,
                    'stage_id' => $stageModels[$pMatch->stageCode]->id,
                    'round_id' => $roundModels[$pMatch->roundKey]->id,
                    'group_id' => $pMatch->groupCode ? ($groupModels[$pMatch->groupCode]->id ?? null) : null,
                    'match_number' => $pMatch->matchNumber,
                    'bracket_position' => $pMatch->bracketPosition,
                    'bracket_side' => $pMatch->bracketSide,
                    'team_a_id' => $pMatch->teamAId,
                    'team_b_id' => $pMatch->teamBId,
                    'winner_team_id' => $pMatch->winnerTeamId,
                    'chicas_to_win' => $phaseCfg['chicas_to_win'],
                    'best_of' => $phaseCfg['best_of'],
                    'is_bye' => $pMatch->isBye,
                    'is_locked' => $pMatch->isLocked,
                    'status' => $status,
                    'notes' => $pMatch->notes,
                ]);
            }

            foreach ($plan->dependencies as $pDep) {
                MatchDependency::query()->create([
                    'tournament_id' => $tournament->id,
                    'source_match_id' => $matchModels[$pDep->sourceMatchKey]->id,
                    'target_match_id' => $matchModels[$pDep->targetMatchKey]->id,
                    'outcome_type' => $pDep->outcomeType,
                    'target_slot' => $pDep->targetSlot,
                ]);
            }

            // Initialize standings rows for primary stage (or per group)
            $firstStage = reset($stageModels);
            if ($firstStage !== false) {
                if ($groupModels !== []) {
                    foreach ($plan->groups as $pGroup) {
                        $group = $groupModels[$pGroup->code];
                        foreach ($pGroup->teamIds as $pos => $teamId) {
                            TournamentStanding::query()->create([
                                'tournament_id' => $tournament->id,
                                'stage_id' => $firstStage->id,
                                'group_id' => $group->id,
                                'team_id' => $teamId,
                                'position' => $pos + 1,
                            ]);
                        }
                    }
                } else {
                    foreach ($plan->seededTeamIds as $pos => $teamId) {
                        TournamentStanding::query()->create([
                            'tournament_id' => $tournament->id,
                            'stage_id' => $firstStage->id,
                            'group_id' => null,
                            'team_id' => $teamId,
                            'position' => $pos + 1,
                        ]);
                    }
                }
            }

            $tournament->update([
                'draw_seed' => $plan->seed,
                'draw_executed_at' => now()->utc(),
                'version' => $tournament->version + 1,
            ]);

            $this->audit->log(
                action: 'brackets_generated',
                tournament: $tournament,
                actor: $actor,
                subjectType: Tournament::class,
                subjectId: $tournament->id,
                newValues: [
                    'format' => $plan->format->value,
                    'draw_seed' => $plan->seed,
                    'matches_count' => count($plan->matches),
                ],
            );
        });
    }
}
