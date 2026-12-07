<?php

namespace App\Services\Scoring;

use App\Enums\MatchStatus;
use App\Enums\ScoreEventType;
use App\Enums\TournamentStatus;
use App\Exceptions\ScoringConflictException;
use App\Models\MatchDependency;
use App\Models\MatchGame;
use App\Models\ScoreEvent;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentRule;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Standings\StandingsService;
use App\Services\Tournament\TournamentRecoveryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ScoringService
{
    public function __construct(
        private readonly MatchResultService $resultService,
        private readonly StandingsService $standings,
        private readonly AuditService $audit,
        private readonly TournamentRecoveryService $recovery,
    ) {}

    public function ensureActiveGame(TournamentMatch $match): MatchGame
    {
        $active = MatchGame::query()
            ->where('match_id', $match->id)
            ->where('status', 'in_progress')
            ->orderBy('game_number')
            ->first();

        if ($active !== null) {
            return $active;
        }

        $nextNumber = (int) ($match->games()->where('status', '!=', 'voided')->max('game_number') ?? 0) + 1;

        return MatchGame::query()->create([
            'tournament_id' => $match->tournament_id,
            'match_id' => $match->id,
            'game_number' => $nextNumber,
            'team_a_points' => 0,
            'team_b_points' => 0,
            'status' => 'in_progress',
            'version' => 1,
            'started_at' => now()->utc(),
        ]);
    }

    /**
     * Record a scoring action atomically with Cuarenta rule enforcement, idempotency, and optimistic concurrency.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public function recordEvent(
        TournamentMatch $match,
        int $teamId,
        ScoreEventType $eventType,
        ?int $customPoints = null,
        ?string $operationUuid = null,
        ?int $expectedVersion = null,
        ?User $actor = null,
        ?int $memberId = null,
        ?string $scoringMode = null,
        ?string $reason = null,
        array $metadata = [],
    ): array {
        $opUuid = $operationUuid ?: (string) Str::uuid();

        // 1. Idempotency check BEFORE mutating anything
        $existingEvent = ScoreEvent::query()->where('operation_uuid', $opUuid)->first();
        if ($existingEvent !== null) {
            $freshMatch = $match->fresh(['games', 'teamA', 'teamB', 'table']);

            return [
                'idempotent_replay' => true,
                'event' => $existingEvent,
                'match' => $freshMatch,
            ];
        }

        $completedMatchToFinalize = null;
        $winnerIdToFinalize = null;

        $result = DB::transaction(function () use (
            $match,
            $teamId,
            $eventType,
            $customPoints,
            $opUuid,
            $expectedVersion,
            $actor,
            $memberId,
            $scoringMode,
            $reason,
            $metadata,
            &$completedMatchToFinalize,
            &$winnerIdToFinalize,
        ): array {
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);
            $tournament = Tournament::query()->findOrFail($lockedMatch->tournament_id);
            $rule = $tournament->activeRule;

            if ($lockedMatch->is_bye || in_array($lockedMatch->status, [MatchStatus::Completed, MatchStatus::Cancelled], true)) {
                throw new RuntimeException('Este enfrentamiento ya concluyó y no admite nuevas anotaciones.');
            }

            if ($teamId !== $lockedMatch->team_a_id && $teamId !== $lockedMatch->team_b_id) {
                throw new InvalidArgumentException('La pareja seleccionada no participa en este enfrentamiento.');
            }

            // Optimistic concurrency check (Section 22)
            if ($expectedVersion !== null && $lockedMatch->version !== $expectedVersion) {
                throw new ScoringConflictException(
                    'El marcador fue actualizado por otro anotador. Sincroniza el estado actual antes de reintentar.',
                    [
                        'match_id' => $lockedMatch->id,
                        'server_version' => $lockedMatch->version,
                        'team_a_chicas' => $lockedMatch->team_a_chicas,
                        'team_b_chicas' => $lockedMatch->team_b_chicas,
                        'active_game' => $this->ensureActiveGame($lockedMatch)->only(['id', 'game_number', 'team_a_points', 'team_b_points']),
                    ],
                );
            }

            // Transition match to in_progress on first point
            if (in_array($lockedMatch->status, [MatchStatus::Pending, MatchStatus::Scheduled], true)) {
                $lockedMatch->update([
                    'status' => MatchStatus::InProgress,
                    'started_at' => $lockedMatch->started_at ?? now()->utc(),
                ]);
            }

            $game = $this->ensureActiveGame($lockedMatch);
            $game = MatchGame::query()->lockForUpdate()->findOrFail($game->id);

            $isTeamA = ($teamId === $lockedMatch->team_a_id);
            $currentPoints = $isTeamA ? $game->team_a_points : $game->team_b_points;
            $mode = $scoringMode ?: ($rule?->default_scoring_mode ?? 'regulatory');

            $pointsDelta = $this->calculateValidatedPointsDelta(
                rule: $rule,
                eventType: $eventType,
                currentPoints: $currentPoints,
                customPoints: $customPoints,
                mode: $mode,
                metadata: $metadata,
            );

            $targetPoints = $rule?->target_points ?? 40;
            $newScore = $currentPoints + $pointsDelta;

            if ($pointsDelta < 0) {
                $newScore = max(0, $newScore);
                $pointsDelta = $newScore - $currentPoints;
            } elseif ($newScore > $targetPoints) {
                if ($rule !== null && ! $rule->allow_overflow_from_36 && $currentPoints < ($targetPoints - 2)) {
                    throw new InvalidArgumentException("La jugada excede el objetivo de {$targetPoints} puntos según el reglamento configurado.");
                }
                // Standard Cuarenta closes cleanly at 40 (e.g. 36 + 4 = 40, or 38 + 2 = 40)
                $newScore = $targetPoints;
                $pointsDelta = $newScore - $currentPoints;
            }

            $newA = $isTeamA ? $newScore : $game->team_a_points;
            $newB = $isTeamA ? $game->team_b_points : $newScore;

            $event = ScoreEvent::query()->create([
                'tournament_id' => $lockedMatch->tournament_id,
                'match_id' => $lockedMatch->id,
                'match_game_id' => $game->id,
                'team_id' => $teamId,
                'operation_uuid' => $opUuid,
                'event_type' => $eventType,
                'points_delta' => $pointsDelta,
                'team_a_score_after' => $newA,
                'team_b_score_after' => $newB,
                'recorded_by_user_id' => $actor?->id,
                'recorded_by_member_id' => $memberId,
                'reason' => $reason,
                'metadata' => $metadata,
                'client_timestamp' => now()->utc(),
            ]);

            $game->update([
                'team_a_points' => $newA,
                'team_b_points' => $newB,
                'version' => $game->version + 1,
            ]);

            // Check if this play won the juego (reached targetPoints)
            $chicaClosed = false;
            $matchCompleted = false;

            if ($newScore >= $targetPoints) {
                $chicaClosed = true;
                $loserPoints = $isTeamA ? $newB : $newA;
                $isZapatero = ($rule?->zapatero_enabled ?? true) && $loserPoints <= ($rule?->zapatero_points_threshold ?? 0);

                $game->update([
                    'winner_team_id' => $teamId,
                    'is_zapatero' => $isZapatero,
                    'status' => 'completed',
                    'completed_at' => now()->utc(),
                ]);

                $lockedMatch->increment($isTeamA ? 'team_a_chicas' : 'team_b_chicas');
                $lockedMatch->update([
                    'team_a_total_points' => $lockedMatch->team_a_total_points + $newA,
                    'team_b_total_points' => $lockedMatch->team_b_total_points + $newB,
                    'version' => $lockedMatch->version + 1,
                ]);
                $lockedMatch->refresh();

                $winnerChicas = $isTeamA ? $lockedMatch->team_a_chicas : $lockedMatch->team_b_chicas;
                if ($winnerChicas >= $lockedMatch->chicas_to_win) {
                    $matchCompleted = true;
                    $completedMatchToFinalize = $lockedMatch;
                    $winnerIdToFinalize = $teamId;
                } else {
                    // Start next juego cleanly
                    $this->ensureActiveGame($lockedMatch);
                }
            } else {
                $lockedMatch->update(['version' => $lockedMatch->version + 1]);
                $tournament->bumpVersion();
            }

            return [
                'idempotent_replay' => false,
                'event' => $event,
                'chica_closed' => $chicaClosed,
                'match_completed' => $matchCompleted,
                'match' => $lockedMatch->fresh(['games', 'teamA', 'teamB', 'table']),
            ];
        });

        if ($completedMatchToFinalize !== null && $winnerIdToFinalize !== null) {
            $finalized = $this->resultService->finalizeMatch($completedMatchToFinalize, $winnerIdToFinalize, $actor);
            $result['match'] = $finalized->load(['games', 'teamA', 'teamB', 'table']);
        }

        return $result;
    }

    /**
     * Validate Cuarenta Ecuadoriano scoring rules (30 rule, 38 rule, carton, penalties).
     *
     * @param  array<string, mixed>  $metadata
     */
    private function calculateValidatedPointsDelta(
        ?TournamentRule $rule,
        ScoreEventType $eventType,
        int $currentPoints,
        ?int $customPoints,
        string $mode,
        array $metadata,
    ): int {
        $target = $rule?->target_points ?? 40;
        $caidaPts = $rule?->caida_points ?? 2;
        $limpiaPts = $rule?->limpia_points ?? 2;
        $caidaLimpiaPts = $rule?->caida_y_limpia_points ?? 2;
        $rondaPts = $rule?->ronda_points ?? 2;
        $ronda4Pts = $rule?->ronda_four_cards_points ?? 2;

        if ($eventType === ScoreEventType::Penalty) {
            if ($rule && ! $rule->penalties_enabled) {
                throw new InvalidArgumentException('Las penalizaciones están desactivadas en el reglamento de este torneo.');
            }
            $pts = abs((int) ($customPoints ?? 2));

            return -$pts;
        }

        if ($eventType === ScoreEventType::ManualCorrection) {
            return (int) ($customPoints ?? 0);
        }

        // Rule of 38: from 38 only Caída (or Caída y limpia) can close the juego!
        if (
            $mode === 'regulatory'
            && ($rule?->rule_38_only_caida ?? true)
            && $currentPoints >= ($target - 2)
            && $currentPoints < $target
            && ! in_array($eventType, [ScoreEventType::Caida, ScoreEventType::CaidaYLimpia], true)
        ) {
            throw new InvalidArgumentException('Regla del 38: estando en 38 o más, únicamente una Caída válida permite cerrar el juego.');
        }

        // Rule of 30: Ronda disabled at or above threshold
        if (
            $mode === 'regulatory'
            && in_array($eventType, [ScoreEventType::Ronda, ScoreEventType::Ronda4], true)
            && $rule?->ronda_disabled_from_points !== null
            && $currentPoints >= $rule->ronda_disabled_from_points
        ) {
            throw new InvalidArgumentException("Regla de los {$rule->ronda_disabled_from_points}: no se puede cantar ronda desde los {$rule->ronda_disabled_from_points} puntos.");
        }

        return match ($eventType) {
            ScoreEventType::Caida => $caidaPts,
            ScoreEventType::Limpia => $limpiaPts,
            ScoreEventType::CaidaYLimpia => $caidaLimpiaPts,
            ScoreEventType::Ronda => $rondaPts,
            ScoreEventType::Ronda4 => $ronda4Pts,
            ScoreEventType::Carton => $this->calculateCartonPoints($rule, $customPoints, $metadata),
            ScoreEventType::PointsQuick, ScoreEventType::CustomPoints => $this->validateDirectPoints($customPoints, $mode),
            default => throw new InvalidArgumentException('Tipo de anotación no soportado directamente.'),
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function calculateCartonPoints(?TournamentRule $rule, ?int $customPoints, array $metadata): int
    {
        if ($rule && ! $rule->carton_enabled) {
            throw new InvalidArgumentException('El conteo de cartón está desactivado en el reglamento.');
        }

        if (isset($metadata['cards_count'])) {
            $cards = (int) $metadata['cards_count'];
            $minCards = $rule?->carton_min_cards ?? 20;
            if ($cards < $minCards) {
                throw new InvalidArgumentException("El cartón requiere al menos {$minCards} cartas recogidas.");
            }
            $base = $rule?->carton_base_points ?? 6;
            $step = $rule?->carton_step_points ?? 1;

            return $base + (($cards - $minCards) * $step);
        }

        $pts = (int) ($customPoints ?? ($rule?->carton_base_points ?? 6));
        if ($pts <= 0) {
            throw new InvalidArgumentException('El cartón debe otorgar al menos 1 punto.');
        }

        return $pts;
    }

    private function validateDirectPoints(?int $customPoints, string $mode): int
    {
        $pts = (int) ($customPoints ?? 0);
        if ($pts <= 0 || $pts > 40) {
            throw new InvalidArgumentException('Los puntos deben estar entre 1 y 40.');
        }

        return $pts;
    }

    /**
     * Undo the most recent non-reversed ScoreEvent of an active game safely.
     */
    public function undoLastEvent(TournamentMatch $match, ?User $actor = null, string $reason = 'Deshacer última anotación'): array
    {
        return DB::transaction(function () use ($match, $actor, $reason): array {
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);
            if ($lockedMatch->status === MatchStatus::Completed) {
                throw new RuntimeException('El enfrentamiento ya finalizó; utiliza la corrección administrativa controlada.');
            }

            $game = $this->ensureActiveGame($lockedMatch);
            $game = MatchGame::query()->lockForUpdate()->findOrFail($game->id);

            $lastEvent = ScoreEvent::query()
                ->where('match_game_id', $game->id)
                ->where('is_reversed', false)
                ->where('event_type', '!=', ScoreEventType::Reversal->value)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $lastEvent) {
                throw new RuntimeException('No hay anotaciones recientes para deshacer en el juego actual.');
            }

            $isTeamA = ($lastEvent->team_id === $lockedMatch->team_a_id);
            $newA = max(0, $game->team_a_points - ($isTeamA ? $lastEvent->points_delta : 0));
            $newB = max(0, $game->team_b_points - ($isTeamA ? 0 : $lastEvent->points_delta));

            $lastEvent->update(['is_reversed' => true]);

            $reversal = ScoreEvent::query()->create([
                'tournament_id' => $lockedMatch->tournament_id,
                'match_id' => $lockedMatch->id,
                'match_game_id' => $game->id,
                'team_id' => $lastEvent->team_id,
                'operation_uuid' => (string) Str::uuid(),
                'event_type' => ScoreEventType::Reversal,
                'points_delta' => -$lastEvent->points_delta,
                'team_a_score_after' => $newA,
                'team_b_score_after' => $newB,
                'recorded_by_user_id' => $actor?->id,
                'reverses_event_id' => $lastEvent->id,
                'reason' => $reason,
            ]);

            $game->update([
                'team_a_points' => $newA,
                'team_b_points' => $newB,
                'version' => $game->version + 1,
            ]);

            $lockedMatch->update(['version' => $lockedMatch->version + 1]);
            $lockedMatch->tournament->bumpVersion();

            $this->audit->log(
                action: 'score_event_undone',
                tournament: $lockedMatch->tournament,
                actor: $actor,
                subjectType: ScoreEvent::class,
                subjectId: $lastEvent->id,
                oldValues: ['team_a' => $game->team_a_points, 'team_b' => $game->team_b_points],
                newValues: ['team_a' => $newA, 'team_b' => $newB],
                reason: $reason,
            );

            return [
                'reversal' => $reversal,
                'match' => $lockedMatch->fresh(['games', 'teamA', 'teamB']),
            ];
        });
    }

    /**
     * Record a final game score (e.g. 40-24) or finalize the entire match in one step.
     *
     * @return array<string, mixed>
     */
    public function recordFinalResult(
        TournamentMatch $match,
        int $winnerTeamId,
        int $teamAPoints = 40,
        int $teamBPoints = 0,
        ?int $teamAChicas = null,
        ?int $teamBChicas = null,
        bool $finalizeFullMatch = false,
        ?User $actor = null,
        ?int $memberId = null,
    ): array {
        if ($winnerTeamId !== $match->team_a_id && $winnerTeamId !== $match->team_b_id) {
            throw new InvalidArgumentException('La pareja ganadora debe pertenecer a este enfrentamiento.');
        }

        $completedMatchToFinalize = null;

        $result = DB::transaction(function () use (
            $match,
            $winnerTeamId,
            $teamAPoints,
            $teamBPoints,
            $teamAChicas,
            $teamBChicas,
            $finalizeFullMatch,
            $actor,
            $memberId,
            &$completedMatchToFinalize,
        ): array {
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);
            if ($lockedMatch->is_bye || in_array($lockedMatch->status, [MatchStatus::Completed, MatchStatus::Cancelled], true)) {
                throw new RuntimeException('Este enfrentamiento ya finalizó.');
            }

            if (in_array($lockedMatch->status, [MatchStatus::Pending, MatchStatus::Scheduled], true)) {
                $lockedMatch->update([
                    'status' => MatchStatus::InProgress,
                    'started_at' => $lockedMatch->started_at ?? now()->utc(),
                ]);
            }

            $isTeamA = ($winnerTeamId === $lockedMatch->team_a_id);
            $tournament = Tournament::query()->findOrFail($lockedMatch->tournament_id);
            $rule = $tournament->activeRule;
            $targetPoints = $rule?->target_points ?? 40;

            if ($finalizeFullMatch) {
                $chA = $teamAChicas ?? ($isTeamA ? $lockedMatch->chicas_to_win : 0);
                $chB = $teamBChicas ?? ($isTeamA ? 0 : $lockedMatch->chicas_to_win);

                $game = $this->ensureActiveGame($lockedMatch);
                $game->update([
                    'team_a_points' => max(0, $teamAPoints),
                    'team_b_points' => max(0, $teamBPoints),
                    'winner_team_id' => $winnerTeamId,
                    'status' => 'completed',
                    'completed_at' => now()->utc(),
                ]);

                $lockedMatch->update([
                    'team_a_chicas' => max(0, $chA),
                    'team_b_chicas' => max(0, $chB),
                    'team_a_total_points' => $lockedMatch->team_a_total_points + max(0, $teamAPoints),
                    'team_b_total_points' => $lockedMatch->team_b_total_points + max(0, $teamBPoints),
                    'version' => $lockedMatch->version + 1,
                ]);

                $completedMatchToFinalize = $lockedMatch;

                return ['match_completed' => true, 'match' => $lockedMatch];
            }

            // Record final score of current game only
            $game = MatchGame::query()->lockForUpdate()->findOrFail($this->ensureActiveGame($lockedMatch)->id);
            $finalA = $isTeamA ? max($targetPoints, $teamAPoints) : max(0, min($targetPoints - 1, $teamAPoints));
            $finalB = ! $isTeamA ? max($targetPoints, $teamBPoints) : max(0, min($targetPoints - 1, $teamBPoints));
            $loserPts = $isTeamA ? $finalB : $finalA;
            $isZapatero = ($rule?->zapatero_enabled ?? true) && $loserPts <= ($rule?->zapatero_points_threshold ?? 0);

            ScoreEvent::query()->create([
                'tournament_id' => $lockedMatch->tournament_id,
                'match_id' => $lockedMatch->id,
                'match_game_id' => $game->id,
                'team_id' => $winnerTeamId,
                'operation_uuid' => (string) Str::uuid(),
                'event_type' => ScoreEventType::CustomPoints,
                'points_delta' => $isTeamA ? ($finalA - $game->team_a_points) : ($finalB - $game->team_b_points),
                'team_a_score_after' => $finalA,
                'team_b_score_after' => $finalB,
                'recorded_by_user_id' => $actor?->id,
                'recorded_by_member_id' => $memberId,
                'reason' => 'Resultado final del juego',
            ]);

            $game->update([
                'team_a_points' => $finalA,
                'team_b_points' => $finalB,
                'winner_team_id' => $winnerTeamId,
                'is_zapatero' => $isZapatero,
                'status' => 'completed',
                'completed_at' => now()->utc(),
            ]);

            $lockedMatch->increment($isTeamA ? 'team_a_chicas' : 'team_b_chicas');
            $lockedMatch->update([
                'team_a_total_points' => $lockedMatch->team_a_total_points + $finalA,
                'team_b_total_points' => $lockedMatch->team_b_total_points + $finalB,
                'version' => $lockedMatch->version + 1,
            ]);
            $lockedMatch->refresh();

            $winnerChicas = $isTeamA ? $lockedMatch->team_a_chicas : $lockedMatch->team_b_chicas;
            if ($winnerChicas >= $lockedMatch->chicas_to_win) {
                $completedMatchToFinalize = $lockedMatch;

                return ['match_completed' => true, 'match' => $lockedMatch];
            }

            $this->ensureActiveGame($lockedMatch);
            $tournament->bumpVersion();

            return ['match_completed' => false, 'match' => $lockedMatch->fresh(['games', 'teamA', 'teamB', 'table'])];
        });

        if ($completedMatchToFinalize !== null) {
            $finalized = $this->resultService->finalizeMatch($completedMatchToFinalize, $winnerTeamId, $actor);
            $result['match'] = $finalized->load(['games', 'teamA', 'teamB', 'table']);
        }

        return $result;
    }

    /**
     * Section 27: Controlled result correction & dependency integrity protection.
     *
     * @return array<string, mixed>
     */
    public function correctCompletedMatchResult(
        TournamentMatch $match,
        int $newWinnerTeamId,
        int $newTeamAChicas,
        int $newTeamBChicas,
        string $reason,
        ?User $actor = null,
        bool $invalidateStartedDownstream = false,
    ): array {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Toda corrección administrativa requiere indicar el motivo.');
        }

        if ($newWinnerTeamId !== $match->team_a_id && $newWinnerTeamId !== $match->team_b_id) {
            throw new InvalidArgumentException('El ganador corregido debe ser una de las dos parejas del enfrentamiento.');
        }

        $tournament = $match->tournament;
        $this->recovery->createSnapshot($tournament, 'pre_match_result_correction', $actor);

        return DB::transaction(function () use (
            $match,
            $tournament,
            $newWinnerTeamId,
            $newTeamAChicas,
            $newTeamBChicas,
            $reason,
            $actor,
            $invalidateStartedDownstream,
        ): array {
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);
            $oldValues = [
                'winner_team_id' => $lockedMatch->winner_team_id,
                'team_a_chicas' => $lockedMatch->team_a_chicas,
                'team_b_chicas' => $lockedMatch->team_b_chicas,
                'status' => $lockedMatch->status->value,
            ];

            // Analyze downstream dependencies before mutating!
            $affectedStarted = $this->findStartedDownstreamMatches($lockedMatch);
            if ($affectedStarted !== [] && ! $invalidateStartedDownstream) {
                return [
                    'requires_confirmation' => true,
                    'affected_matches' => $affectedStarted,
                    'message' => 'Existen enfrentamientos posteriores que ya iniciaron o finalizaron. Confirma la invalidación controlada para continuar.',
                ];
            }

            $newLoserTeamId = $newWinnerTeamId === $lockedMatch->team_a_id
                ? $lockedMatch->team_b_id
                : $lockedMatch->team_a_id;

            $lockedMatch->update([
                'winner_team_id' => $newWinnerTeamId,
                'loser_team_id' => $newLoserTeamId,
                'team_a_chicas' => $newTeamAChicas,
                'team_b_chicas' => $newTeamBChicas,
                'status' => MatchStatus::Completed,
                'version' => $lockedMatch->version + 1,
            ]);

            // Update or invalidate downstream matches safely
            $deps = MatchDependency::query()
                ->where('source_match_id', $lockedMatch->id)
                ->get();

            foreach ($deps as $dep) {
                $target = TournamentMatch::query()->lockForUpdate()->find($dep->target_match_id);
                if (! $target) {
                    continue;
                }
                $newTeam = $dep->outcome_type === 'loser' ? $newLoserTeamId : $newWinnerTeamId;
                $col = $dep->target_slot === 'team_b' ? 'team_b_id' : 'team_a_id';

                if (in_array($target->status, [MatchStatus::Pending, MatchStatus::Scheduled], true)) {
                    $target->update([$col => $newTeam, 'version' => $target->version + 1]);
                } elseif ($invalidateStartedDownstream) {
                    $this->resetDownstreamTree($target, $col, $newTeam);
                }
            }

            // Re-evaluate standings and tournament completion / champion
            $this->standings->recalculateForTournament($tournament);
            if ($invalidateStartedDownstream) {
                $tournament->update([
                    'status' => TournamentStatus::InProgress,
                    'completed_at' => null,
                    'champion_team_id' => null,
                    'runner_up_team_id' => null,
                    'third_place_team_id' => null,
                ]);
            } elseif ($tournament->status === TournamentStatus::Completed) {
                $this->resultService->evaluateTournamentCompletion($tournament->fresh(), $actor);
            }

            $tournament->bumpVersion();

            $this->audit->log(
                action: 'match_result_corrected',
                tournament: $tournament,
                actor: $actor,
                subjectType: TournamentMatch::class,
                subjectId: $lockedMatch->id,
                oldValues: $oldValues,
                newValues: [
                    'winner_team_id' => $newWinnerTeamId,
                    'team_a_chicas' => $newTeamAChicas,
                    'team_b_chicas' => $newTeamBChicas,
                    'invalidated_downstream' => $invalidateStartedDownstream,
                ],
                reason: $reason,
            );

            return [
                'requires_confirmation' => false,
                'corrected' => true,
                'match' => $lockedMatch->fresh(['teamA', 'teamB', 'winner']),
            ];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function findStartedDownstreamMatches(TournamentMatch $root): array
    {
        $visited = [];
        $queue = [$root->id];
        $affected = [];

        while ($queue !== []) {
            $currId = array_shift($queue);
            $deps = MatchDependency::query()->where('source_match_id', $currId)->get();
            foreach ($deps as $dep) {
                if (isset($visited[$dep->target_match_id])) {
                    continue;
                }
                $visited[$dep->target_match_id] = true;
                $target = TournamentMatch::query()->find($dep->target_match_id);
                if (! $target) {
                    continue;
                }
                if (in_array($target->status, [MatchStatus::InProgress, MatchStatus::AwaitingConfirmation, MatchStatus::Completed], true)) {
                    $affected[] = [
                        'match_id' => $target->id,
                        'match_number' => $target->match_number,
                        'status' => $target->status->value,
                    ];
                }
                $queue[] = $target->id;
            }
        }

        return $affected;
    }

    private function resetDownstreamTree(TournamentMatch $target, string $updatedCol, ?int $newTeamId): void
    {
        $hasA = ($updatedCol === 'team_a_id') ? ($newTeamId !== null) : ($target->team_a_id !== null);
        $hasB = ($updatedCol === 'team_b_id') ? ($newTeamId !== null) : ($target->team_b_id !== null);

        $target->update([
            $updatedCol => $newTeamId,
            'winner_team_id' => null,
            'loser_team_id' => null,
            'team_a_chicas' => 0,
            'team_b_chicas' => 0,
            'team_a_total_points' => 0,
            'team_b_total_points' => 0,
            'status' => ($hasA && $hasB) ? MatchStatus::Scheduled : MatchStatus::Pending,
            'completed_at' => null,
            'version' => $target->version + 1,
        ]);

        // Mark existing games voided (preserves audit history)
        $target->games()->update(['status' => 'voided']);

        foreach ($target->outgoingDependencies as $dep) {
            $child = TournamentMatch::query()->lockForUpdate()->find($dep->target_match_id);
            if ($child) {
                $childCol = $dep->target_slot === 'team_b' ? 'team_b_id' : 'team_a_id';
                $this->resetDownstreamTree($child, $childCol, null);
            }
        }
    }
}
