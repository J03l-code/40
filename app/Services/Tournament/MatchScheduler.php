<?php

namespace App\Services\Tournament;

use App\Enums\MatchStatus;
use App\Enums\TableStatus;
use App\Models\MatchAssignment;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentTable;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MatchScheduler
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function activeMatchesCount(Tournament $tournament): int
    {
        return TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->whereIn('status', [MatchStatus::InProgress->value, MatchStatus::AwaitingConfirmation->value])
            ->count();
    }

    public function effectiveSimultaneousLimit(Tournament $tournament): int
    {
        $usableTables = TournamentTable::query()
            ->where('tournament_id', $tournament->id)
            ->where('status', '!=', TableStatus::OutOfService->value)
            ->count();

        return max(0, min(
            (int) $tournament->max_simultaneous_matches,
            (int) $tournament->decks_count,
            $usableTables,
        ));
    }

    /**
     * Find all matches ready to play whose teams are not currently busy in another active match.
     *
     * @return Collection<int, TournamentMatch>
     */
    public function eligibleNextMatches(Tournament $tournament): Collection
    {
        $busyTeamIds = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->whereIn('status', [MatchStatus::InProgress->value, MatchStatus::AwaitingConfirmation->value])
            ->get(['team_a_id', 'team_b_id'])
            ->flatMap(fn (TournamentMatch $m): array => array_filter([$m->team_a_id, $m->team_b_id]))
            ->unique()
            ->all();

        $candidates = TournamentMatch::query()
            ->with(['teamA', 'teamB', 'round', 'table'])
            ->where('tournament_id', $tournament->id)
            ->where('is_bye', false)
            ->whereNotNull('team_a_id')
            ->whereNotNull('team_b_id')
            ->whereIn('status', [MatchStatus::Pending->value, MatchStatus::Scheduled->value])
            ->orderBy('round_id')
            ->orderBy('match_number')
            ->get();

        return $candidates->filter(function (TournamentMatch $m) use ($busyTeamIds): bool {
            return ! in_array($m->team_a_id, $busyTeamIds, true)
                && ! in_array($m->team_b_id, $busyTeamIds, true);
        })->values();
    }

    /**
     * Suggest the best next match for a free table.
     */
    public function suggestNextMatch(Tournament $tournament): ?TournamentMatch
    {
        if ($this->activeMatchesCount($tournament) >= $this->effectiveSimultaneousLimit($tournament)) {
            return null;
        }

        return $this->eligibleNextMatches($tournament)->first();
    }

    /**
     * Assign a table to a match safely with deck, table, and team conflict validation.
     */
    public function assignTable(
        Tournament $tournament,
        TournamentMatch $match,
        TournamentTable $table,
        ?User $actor = null,
        bool $markInPlay = false,
    ): TournamentMatch {
        if ($match->tournament_id !== $tournament->id || $table->tournament_id !== $tournament->id) {
            throw new RuntimeException('La mesa o el enfrentamiento no pertenecen a este torneo.');
        }

        if ($match->is_bye || $match->status->isTerminal()) {
            throw new RuntimeException('No se puede asignar mesa a un pase directo o enfrentamiento terminado.');
        }

        if ($table->status === TableStatus::OutOfService) {
            throw new RuntimeException("La {$table->name} está fuera de servicio.");
        }

        return DB::transaction(function () use ($tournament, $match, $table, $actor, $markInPlay): TournamentMatch {
            $lockedTable = TournamentTable::query()->lockForUpdate()->findOrFail($table->id);
            $lockedMatch = TournamentMatch::query()->lockForUpdate()->findOrFail($match->id);

            $tableOccupied = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->where('table_id', $lockedTable->id)
                ->where('id', '!=', $lockedMatch->id)
                ->whereIn('status', [MatchStatus::InProgress->value, MatchStatus::AwaitingConfirmation->value, MatchStatus::Scheduled->value])
                ->exists();

            if ($tableOccupied || in_array($lockedTable->status, [TableStatus::InPlay, TableStatus::Reserved], true)) {
                throw new RuntimeException("La {$lockedTable->name} ya tiene un enfrentamiento activo o reservado.");
            }

            if ($markInPlay) {
                $active = $this->activeMatchesCount($tournament);
                $limit = $this->effectiveSimultaneousLimit($tournament);
                if ($active >= $limit) {
                    throw new RuntimeException("Límite simultáneo alcanzado ({$active}/{$limit} por mesas/barajas disponibles).");
                }
            }

            // Ensure neither team is currently playing on another table
            $teamIds = array_filter([$lockedMatch->team_a_id, $lockedMatch->team_b_id]);
            if ($teamIds !== []) {
                $busy = TournamentMatch::query()
                    ->where('tournament_id', $tournament->id)
                    ->where('id', '!=', $lockedMatch->id)
                    ->whereIn('status', [MatchStatus::InProgress->value, MatchStatus::AwaitingConfirmation->value])
                    ->where(function ($q) use ($teamIds): void {
                        $q->whereIn('team_a_id', $teamIds)->orWhereIn('team_b_id', $teamIds);
                    })
                    ->exists();

                if ($busy) {
                    throw new RuntimeException('Una de las parejas ya se encuentra disputando otro enfrentamiento simultáneamente.');
                }
            }

            // Release previous assignment if any
            MatchAssignment::query()
                ->where('match_id', $lockedMatch->id)
                ->where('status', 'active')
                ->update(['status' => 'reassigned', 'released_at' => now()->utc()]);

            if ($lockedMatch->table_id !== null && $lockedMatch->table_id !== $lockedTable->id) {
                TournamentTable::query()
                    ->where('id', $lockedMatch->table_id)
                    ->whereIn('status', [TableStatus::Reserved->value, TableStatus::InPlay->value])
                    ->update(['status' => TableStatus::Available]);
            }

            MatchAssignment::query()->create([
                'tournament_id' => $tournament->id,
                'match_id' => $lockedMatch->id,
                'table_id' => $lockedTable->id,
                'assigned_by_user_id' => $actor?->id,
                'assigned_at' => now()->utc(),
                'status' => 'active',
            ]);

            $lockedTable->update([
                'status' => $markInPlay ? TableStatus::InPlay : TableStatus::Reserved,
            ]);

            $lockedMatch->update([
                'table_id' => $lockedTable->id,
                'status' => $markInPlay ? MatchStatus::InProgress : MatchStatus::Scheduled,
                'started_at' => $markInPlay ? ($lockedMatch->started_at ?? now()->utc()) : $lockedMatch->started_at,
                'version' => $lockedMatch->version + 1,
            ]);

            $tournament->bumpVersion();

            $this->audit->log(
                action: 'table_assigned',
                tournament: $tournament,
                actor: $actor,
                subjectType: TournamentMatch::class,
                subjectId: $lockedMatch->id,
                newValues: ['table_id' => $lockedTable->id, 'table_name' => $lockedTable->name, 'in_play' => $markInPlay],
            );

            $this->notifications->notifyTournamentMembers(
                tournament: $tournament,
                type: 'table_assigned',
                title: "Mesa asignada: {$lockedTable->name}",
                body: "El enfrentamiento #{$lockedMatch->match_number} fue asignado a {$lockedTable->name}.",
                data: ['match_id' => $lockedMatch->id, 'table_id' => $lockedTable->id],
            );

            return $lockedMatch->fresh(['table', 'teamA', 'teamB']);
        });
    }

    /**
     * Automatically assign available tables + decks to ready matches up to simultaneous limit.
     *
     * @return list<TournamentMatch>
     */
    public function autoAssignAvailableTables(Tournament $tournament, ?User $actor = null, bool $markInPlay = false): array
    {
        $assigned = [];
        $availableTables = TournamentTable::query()
            ->where('tournament_id', $tournament->id)
            ->where('status', TableStatus::Available->value)
            ->orderBy('table_number')
            ->get();

        $limit = $this->effectiveSimultaneousLimit($tournament);
        $currentActiveOrReserved = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->whereNotNull('table_id')
            ->whereIn('status', [MatchStatus::InProgress->value, MatchStatus::Scheduled->value, MatchStatus::AwaitingConfirmation->value])
            ->count();

        $remainingCapacity = max(0, $limit - $currentActiveOrReserved);
        if ($remainingCapacity === 0 || $availableTables->isEmpty()) {
            return [];
        }

        $eligible = $this->eligibleNextMatches($tournament)->filter(fn (TournamentMatch $m): bool => $m->table_id === null);

        foreach ($availableTables as $table) {
            if ($remainingCapacity <= 0) {
                break;
            }
            $next = $eligible->shift();
            if ($next === null) {
                break;
            }

            // Refresh exclusion if a team from $next appears later in $eligible (never in same round normally, extra safe)
            $usedTeams = array_filter([$next->team_a_id, $next->team_b_id]);
            $eligible = $eligible->filter(fn (TournamentMatch $m): bool => ! in_array($m->team_a_id, $usedTeams, true) && ! in_array($m->team_b_id, $usedTeams, true))->values();

            $assigned[] = $this->assignTable($tournament, $next, $table, $actor, markInPlay: $markInPlay);
            $remainingCapacity--;
        }

        return $assigned;
    }

    public function releaseTable(Tournament $tournament, TournamentMatch $match): void
    {
        if ($match->table_id === null) {
            return;
        }

        MatchAssignment::query()
            ->where('match_id', $match->id)
            ->where('status', 'active')
            ->update(['status' => 'completed', 'released_at' => now()->utc()]);

        TournamentTable::query()
            ->where('id', $match->table_id)
            ->where('tournament_id', $tournament->id)
            ->where('status', '!=', TableStatus::OutOfService->value)
            ->update(['status' => TableStatus::Available]);
    }
}
