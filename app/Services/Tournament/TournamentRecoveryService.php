<?php

namespace App\Services\Tournament;

use App\Enums\MatchStatus;
use App\Enums\TableStatus;
use App\Enums\TournamentStatus;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentMember;
use App\Models\TournamentSnapshot;
use App\Models\TournamentTable;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TournamentRecoveryService
{
    public function __construct(
        private readonly AuditService $audit,
    ) {}

    public function createSnapshot(Tournament $tournament, string $triggerAction, ?User $actor = null): TournamentSnapshot
    {
        $tournament->load([
            'activeRule',
            'teams.players',
            'stages',
            'groups.members',
            'rounds',
            'tables',
            'matches.games',
            'standings',
        ]);

        $payloadArray = [
            'tournament' => $tournament->only([
                'id', 'status', 'format', 'format_config', 'draw_seed',
                'version', 'champion_team_id', 'runner_up_team_id', 'third_place_team_id',
            ]),
            'teams' => $tournament->teams->map->only(['id', 'code', 'name', 'draw_seed_order', 'status'])->all(),
            'tables' => $tournament->tables->map->only(['id', 'table_number', 'status'])->all(),
            'matches' => $tournament->matches->map(fn (TournamentMatch $m): array => [
                'id' => $m->id,
                'match_number' => $m->match_number,
                'round_id' => $m->round_id,
                'table_id' => $m->table_id,
                'team_a_id' => $m->team_a_id,
                'team_b_id' => $m->team_b_id,
                'winner_team_id' => $m->winner_team_id,
                'loser_team_id' => $m->loser_team_id,
                'team_a_chicas' => $m->team_a_chicas,
                'team_b_chicas' => $m->team_b_chicas,
                'team_a_total_points' => $m->team_a_total_points,
                'team_b_total_points' => $m->team_b_total_points,
                'is_bye' => $m->is_bye,
                'is_locked' => $m->is_locked,
                'status' => $m->status->value,
            ])->all(),
        ];

        $json = json_encode($payloadArray, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $checksum = hash('sha256', $json);

        return TournamentSnapshot::query()->create([
            'tournament_id' => $tournament->id,
            'created_by_user_id' => $actor?->id,
            'trigger_action' => $triggerAction,
            'version' => $tournament->version,
            'payload' => $json,
            'checksum' => $checksum,
            'created_at' => now()->utc(),
        ]);
    }

    public function verifySnapshot(TournamentSnapshot $snapshot): bool
    {
        return hash_equals($snapshot->checksum, hash('sha256', $snapshot->payload));
    }

    public function restoreSnapshot(Tournament $tournament, TournamentSnapshot $snapshot, ?User $actor = null): void
    {
        if ($snapshot->tournament_id !== $tournament->id) {
            throw new RuntimeException('La instantánea no pertenece a este torneo.');
        }

        if (! $this->verifySnapshot($snapshot)) {
            throw new RuntimeException('La integridad de la instantánea falló (checksum inválido).');
        }

        $data = json_decode($snapshot->payload, true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($tournament, $snapshot, $data, $actor): void {
            $tMeta = $data['tournament'] ?? [];
            $tournament->update([
                'status' => TournamentStatus::from($tMeta['status']),
                'champion_team_id' => $tMeta['champion_team_id'] ?? null,
                'runner_up_team_id' => $tMeta['runner_up_team_id'] ?? null,
                'third_place_team_id' => $tMeta['third_place_team_id'] ?? null,
            ]);

            foreach ($data['tables'] ?? [] as $tRow) {
                TournamentTable::query()
                    ->where('tournament_id', $tournament->id)
                    ->where('id', $tRow['id'])
                    ->update(['status' => TableStatus::from($tRow['status'])]);
            }

            foreach ($data['matches'] ?? [] as $mRow) {
                TournamentMatch::query()
                    ->where('tournament_id', $tournament->id)
                    ->where('id', $mRow['id'])
                    ->update([
                        'table_id' => $mRow['table_id'],
                        'team_a_id' => $mRow['team_a_id'],
                        'team_b_id' => $mRow['team_b_id'],
                        'winner_team_id' => $mRow['winner_team_id'],
                        'loser_team_id' => $mRow['loser_team_id'],
                        'team_a_chicas' => $mRow['team_a_chicas'],
                        'team_b_chicas' => $mRow['team_b_chicas'],
                        'team_a_total_points' => $mRow['team_a_total_points'],
                        'team_b_total_points' => $mRow['team_b_total_points'],
                        'is_locked' => (bool) $mRow['is_locked'],
                        'status' => MatchStatus::from($mRow['status']),
                    ]);
            }

            $tournament->bumpVersion();

            $this->audit->log(
                action: 'tournament_snapshot_restored',
                tournament: $tournament,
                actor: $actor,
                subjectType: TournamentSnapshot::class,
                subjectId: $snapshot->id,
                newValues: ['restored_version' => $snapshot->version, 'trigger' => $snapshot->trigger_action],
                reason: 'Restauración desde copia de estado verificada',
            );
        });
    }

    public function linkGuestTournamentToUser(Tournament $tournament, User $user, string $recoveryToken): void
    {
        if ($tournament->owner_user_id !== null && $tournament->owner_user_id !== $user->id) {
            throw new RuntimeException('Este torneo ya está vinculado a otra cuenta.');
        }

        if ($tournament->guest_token_hash === null || ! hash_equals($tournament->guest_token_hash, hash('sha256', $recoveryToken))) {
            throw new RuntimeException('Código de recuperación inválido para vincular este torneo.');
        }

        DB::transaction(function () use ($tournament, $user): void {
            $tournament->update([
                'owner_user_id' => $user->id,
                'guest_token_hash' => null,
            ]);

            TournamentMember::query()->updateOrCreate(
                ['tournament_id' => $tournament->id, 'user_id' => $user->id],
                [
                    'display_name' => $user->name,
                    'role' => 'owner',
                    'is_active' => true,
                ],
            );

            $this->audit->log(
                action: 'guest_tournament_linked',
                tournament: $tournament,
                actor: $user,
                subjectType: Tournament::class,
                subjectId: $tournament->id,
            );
        });
    }
}
