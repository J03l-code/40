<?php

namespace App\Services\Tournament;

use App\Enums\MatchStatus;
use App\Enums\TableStatus;
use App\Enums\TournamentFormat;
use App\Models\MatchDependency;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentTable;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BracketEditorService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly TournamentRecoveryService $recovery,
        private readonly MatchScheduler $scheduler,
    ) {}

    /**
     * Preview locking pre-started physical matches and reorganizing remaining Round 1 teams
     * (handles the mandatory 7-team 2-table test case and arbitrary N-team brackets).
     *
     * @param  list<array{team_a_id: int, team_b_id: int, table_id?: ?int}>  $lockedPairs
     * @return array<string, mixed>
     */
    public function previewLockedReorganization(Tournament $tournament, array $lockedPairs): array
    {
        $conflicts = [];
        $activeTeams = Team::query()
            ->where('tournament_id', $tournament->id)
            ->where('status', 'active')
            ->orderBy('draw_seed_order')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        if ($activeTeams->count() < 2) {
            return ['valid' => false, 'conflicts' => ['No hay suficientes parejas activas en el torneo.']];
        }

        $seenTeams = [];
        $seenTables = [];
        $validatedLocks = [];

        foreach ($lockedPairs as $idx => $pair) {
            $a = (int) ($pair['team_a_id'] ?? 0);
            $b = (int) ($pair['team_b_id'] ?? 0);
            $tableId = isset($pair['table_id']) && $pair['table_id'] !== '' ? (int) $pair['table_id'] : null;

            if (! $activeTeams->has($a) || ! $activeTeams->has($b)) {
                $conflicts[] = 'Pareja inválida en enfrentamiento bloqueado #'.($idx + 1).'.';

                continue;
            }
            if ($a === $b) {
                $conflicts[] = "Una pareja no puede enfrentarse contra sí misma ({$activeTeams[$a]->name}).";

                continue;
            }
            if (isset($seenTeams[$a]) || isset($seenTeams[$b])) {
                $conflicts[] = 'Una pareja aparece duplicada en los enfrentamientos bloqueados.';

                continue;
            }
            if ($tableId !== null) {
                if (isset($seenTables[$tableId])) {
                    $conflicts[] = 'No se pueden asignar dos enfrentamientos bloqueados a la misma mesa simultáneamente.';
                }
                $seenTables[$tableId] = true;
            }

            $seenTeams[$a] = true;
            $seenTeams[$b] = true;
            $validatedLocks[] = [
                'team_a_id' => $a,
                'team_b_id' => $b,
                'table_id' => $tableId,
                'team_a_name' => $activeTeams[$a]->name,
                'team_b_name' => $activeTeams[$b]->name,
            ];
        }

        // Check compatibility with Round 1 capacity (Single/Double Elimination)
        $firstRoundMatches = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->whereHas('round', fn ($q) => $q->where('round_number', 1)->whereIn('bracket_side', ['main', 'winners']))
            ->orderBy('bracket_position')
            ->get();

        if (
            in_array($tournament->format, [TournamentFormat::SingleElimination, TournamentFormat::DoubleElimination], true)
            && count($validatedLocks) > $firstRoundMatches->count()
        ) {
            $conflicts[] = 'Hay más enfrentamientos bloqueados que espacios disponibles en la Ronda 1.';
        }

        // Compute remaining teams, remaining real matches, and BYE slots
        $remainingIds = array_values(array_diff($activeTeams->keys()->all(), array_keys($seenTeams)));
        $totalSlotsR1 = $firstRoundMatches->count();
        $requiredByes = max(0, ($totalSlotsR1 * 2) - $activeTeams->count());
        $remainingMatchesNeeded = $totalSlotsR1 - count($validatedLocks) - $requiredByes;

        if ($remainingMatchesNeeded < 0) {
            $conflicts[] = 'La cantidad de partidas bloqueadas excede el número de enfrentamientos reales de la Ronda 1 (considerando los pases directos requeridos).';
        }

        $plannedRemainingMatches = [];
        $plannedByes = [];

        if ($conflicts === []) {
            $cursor = 0;
            for ($i = 0; $i < $remainingMatchesNeeded; $i++) {
                $tA = $remainingIds[$cursor++] ?? null;
                $tB = $remainingIds[$cursor++] ?? null;
                if ($tA !== null && $tB !== null) {
                    $plannedRemainingMatches[] = [
                        'team_a_id' => $tA,
                        'team_b_id' => $tB,
                        'team_a_name' => $activeTeams[$tA]->name,
                        'team_b_name' => $activeTeams[$tB]->name,
                    ];
                }
            }
            while ($cursor < count($remainingIds)) {
                $tBye = $remainingIds[$cursor++];
                $plannedByes[] = [
                    'team_id' => $tBye,
                    'team_name' => $activeTeams[$tBye]->name,
                ];
            }
        }

        return [
            'valid' => $conflicts === [],
            'conflicts' => $conflicts,
            'locked_matches' => $validatedLocks,
            'reorganized_matches' => $plannedRemainingMatches,
            'bye_teams' => $plannedByes,
        ];
    }

    /**
     * Apply locked matches & reorganize remaining Round 1 slots transactionally without destroying progress.
     *
     * @param  list<array{team_a_id: int, team_b_id: int, table_id?: ?int, mark_in_play?: bool}>  $lockedPairs
     */
    public function applyLockedReorganization(Tournament $tournament, array $lockedPairs, ?User $actor = null, string $reason = 'Ajuste de enfrentamientos en curso'): array
    {
        $preview = $this->previewLockedReorganization($tournament, $lockedPairs);
        if (! $preview['valid']) {
            throw new RuntimeException(implode(' ', $preview['conflicts']));
        }

        $this->recovery->createSnapshot($tournament, 'pre_bracket_lock_reorg', $actor);

        return DB::transaction(function () use ($tournament, $lockedPairs, $preview, $actor, $reason): array {
            $r1Matches = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->whereHas('round', fn ($q) => $q->where('round_number', 1)->whereIn('bracket_side', ['main', 'winners']))
                ->orderBy('bracket_position')
                ->lockForUpdate()
                ->get();

            // Verify none of the R1 matches already have completed scores unless they match the exact locked pair
            $alreadyFinished = $r1Matches->filter(fn (TournamentMatch $m): bool => $m->status === MatchStatus::Completed);
            if ($alreadyFinished->isNotEmpty()) {
                throw new RuntimeException('Existen enfrentamientos ya finalizados en Ronda 1; usa el editor de dependencias o reversión controlada.');
            }

            // Reset downstream Round 2 slots that came from R1 BYEs before reassigning
            foreach ($r1Matches as $r1) {
                $deps = MatchDependency::query()
                    ->where('source_match_id', $r1->id)
                    ->where('outcome_type', 'winner')
                    ->get();

                foreach ($deps as $dep) {
                    $target = TournamentMatch::query()->lockForUpdate()->find($dep->target_match_id);
                    if ($target && $target->status === MatchStatus::Pending) {
                        $col = $dep->target_slot === 'team_a' ? 'team_a_id' : 'team_b_id';
                        $target->update([$col => null]);
                    }
                }

                if ($r1->table_id !== null) {
                    $this->scheduler->releaseTable($tournament, $r1);
                }
            }

            $slotIdx = 0;

            // 1. Place locked matches
            foreach ($preview['locked_matches'] as $idx => $locked) {
                $slot = $r1Matches[$slotIdx++];
                $markInPlay = (bool) ($lockedPairs[$idx]['mark_in_play'] ?? true);
                $slot->update([
                    'team_a_id' => $locked['team_a_id'],
                    'team_b_id' => $locked['team_b_id'],
                    'winner_team_id' => null,
                    'loser_team_id' => null,
                    'is_bye' => false,
                    'is_locked' => true,
                    'table_id' => null,
                    'status' => MatchStatus::Scheduled,
                    'notes' => 'Enfrentamiento bloqueado por el organizador (en curso físico).',
                    'version' => $slot->version + 1,
                ]);

                if (! empty($locked['table_id'])) {
                    $table = TournamentTable::query()
                        ->where('tournament_id', $tournament->id)
                        ->findOrFail((int) $locked['table_id']);
                    $table->update(['status' => TableStatus::Available]);
                    $this->scheduler->assignTable($tournament, $slot, $table, $actor, $markInPlay);
                }
            }

            // 2. Place reorganized remaining matches
            foreach ($preview['reorganized_matches'] as $rem) {
                $slot = $r1Matches[$slotIdx++];
                $slot->update([
                    'team_a_id' => $rem['team_a_id'],
                    'team_b_id' => $rem['team_b_id'],
                    'winner_team_id' => null,
                    'loser_team_id' => null,
                    'is_bye' => false,
                    'is_locked' => false,
                    'table_id' => null,
                    'status' => MatchStatus::Scheduled,
                    'notes' => 'Reorganizado automáticamente preservando partidas bloqueadas.',
                    'version' => $slot->version + 1,
                ]);
            }

            // 3. Place BYEs and propagate to Round 2
            foreach ($preview['bye_teams'] as $bye) {
                $slot = $r1Matches[$slotIdx++];
                $slot->update([
                    'team_a_id' => $bye['team_id'],
                    'team_b_id' => null,
                    'winner_team_id' => $bye['team_id'],
                    'loser_team_id' => null,
                    'is_bye' => true,
                    'is_locked' => false,
                    'table_id' => null,
                    'status' => MatchStatus::Bye,
                    'notes' => 'Pase directo (BYE) tras reorganización controlada.',
                    'version' => $slot->version + 1,
                ]);

                $deps = MatchDependency::query()
                    ->where('source_match_id', $slot->id)
                    ->where('outcome_type', 'winner')
                    ->get();

                foreach ($deps as $dep) {
                    $target = TournamentMatch::query()->lockForUpdate()->find($dep->target_match_id);
                    if ($target) {
                        $col = $dep->target_slot === 'team_a' ? 'team_a_id' : 'team_b_id';
                        $target->update([$col => $bye['team_id']]);
                        if ($target->team_a_id !== null && $target->team_b_id !== null && $target->status === MatchStatus::Pending) {
                            $target->update(['status' => MatchStatus::Scheduled]);
                        }
                    }
                }
            }

            $tournament->bumpVersion();

            $this->audit->log(
                action: 'bracket_reorganized_with_locks',
                tournament: $tournament,
                actor: $actor,
                subjectType: Tournament::class,
                subjectId: $tournament->id,
                newValues: $preview,
                reason: $reason,
            );

            return $preview;
        });
    }

    /**
     * Swap two unstarted/unlocked teams across two matches in the same round.
     */
    public function swapTeams(
        Tournament $tournament,
        TournamentMatch $match1,
        string $slot1,
        TournamentMatch $match2,
        string $slot2,
        ?User $actor = null,
    ): void {
        if ($match1->tournament_id !== $tournament->id || $match2->tournament_id !== $tournament->id) {
            throw new RuntimeException('Los enfrentamientos no pertenecen a este torneo.');
        }

        foreach ([$match1, $match2] as $m) {
            if ($m->is_locked || in_array($m->status, [MatchStatus::InProgress, MatchStatus::AwaitingConfirmation, MatchStatus::Completed], true)) {
                throw new RuntimeException("El enfrentamiento #{$m->match_number} está bloqueado o ya inició y no puede intercambiarse.");
            }
        }

        if ($match1->round_id !== $match2->round_id) {
            throw new RuntimeException('Solo se pueden intercambiar parejas entre posiciones de la misma ronda.');
        }

        $col1 = $slot1 === 'team_b' ? 'team_b_id' : 'team_a_id';
        $col2 = $slot2 === 'team_b' ? 'team_b_id' : 'team_a_id';

        DB::transaction(function () use ($tournament, $match1, $match2, $col1, $col2, $actor): void {
            $m1 = TournamentMatch::query()->lockForUpdate()->findOrFail($match1->id);
            $m2 = $m1->id === $match2->id ? $m1 : TournamentMatch::query()->lockForUpdate()->findOrFail($match2->id);

            $val1 = $m1->{$col1};
            $val2 = $m2->{$col2};

            if ($m1->id === $m2->id) {
                $m1->update([
                    $col1 => $val2,
                    $col2 => $val1,
                    'version' => $m1->version + 1,
                ]);
            } else {
                // Prevent self-match
                $other1 = $col1 === 'team_a_id' ? $m1->team_b_id : $m1->team_a_id;
                $other2 = $col2 === 'team_a_id' ? $m2->team_b_id : $m2->team_a_id;
                if (($val2 !== null && $val2 === $other1) || ($val1 !== null && $val1 === $other2)) {
                    throw new RuntimeException('El intercambio provocaría que una pareja se enfrente contra sí misma.');
                }

                $m1->update([$col1 => $val2, 'version' => $m1->version + 1]);
                $m2->update([$col2 => $val1, 'version' => $m2->version + 1]);

                // Refresh BYE state if swapped with an empty BYE slot
                foreach ([$m1, $m2] as $m) {
                    $m->refresh();
                    if ($m->team_a_id === null && $m->team_b_id !== null) {
                        $m->update(['team_a_id' => $m->team_b_id, 'team_b_id' => null]);
                        $m->refresh();
                    }
                    $isBye = ($m->team_a_id !== null && $m->team_b_id === null);
                    $m->update([
                        'is_bye' => $isBye,
                        'winner_team_id' => $isBye ? $m->team_a_id : null,
                        'status' => $isBye ? MatchStatus::Bye : ($m->team_a_id && $m->team_b_id ? MatchStatus::Scheduled : MatchStatus::Pending),
                    ]);
                }
            }

            $tournament->bumpVersion();
            $this->audit->log(
                action: 'bracket_teams_swapped',
                tournament: $tournament,
                actor: $actor,
                newValues: ['match_1' => $match1->id, 'match_2' => $match2->id],
            );
        });
    }
}
