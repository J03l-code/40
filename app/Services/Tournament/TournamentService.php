<?php

namespace App\Services\Tournament;

use App\Enums\TableStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentRole;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Player;
use App\Models\Team;
use App\Models\TeamPlayer;
use App\Models\Tournament;
use App\Models\TournamentMember;
use App\Models\TournamentRule;
use App\Models\TournamentTable;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TournamentService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly BracketGenerator $bracketGenerator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{tournament: Tournament, guest_recovery_token: ?string}
     */
    public function createTournament(array $data, ?User $owner = null): array
    {
        return DB::transaction(function () use ($data, $owner): array {
            $guestToken = null;
            $guestHash = null;

            if ($owner === null) {
                $guestToken = 'J40R-'.strtoupper(Str::random(16));
                $guestHash = hash('sha256', $guestToken);
            }

            $tablesCount = max(1, (int) ($data['tables_count'] ?? 2));
            $decksCount = max(1, (int) ($data['decks_count'] ?? $tablesCount));

            $tournament = Tournament::query()->create([
                'owner_user_id' => $owner?->id,
                'guest_token_hash' => $guestHash,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'event_date' => $data['event_date'] ?? now()->toDateString(),
                'venue' => $data['venue'] ?? null,
                'visibility' => $data['visibility'] ?? TournamentVisibility::Public,
                'status' => TournamentStatus::Draft,
                'format' => $data['format'] ?? TournamentFormat::SingleElimination,
                'format_config' => $data['format_config'] ?? ['third_place_match' => false],
                'max_simultaneous_matches' => (int) ($data['max_simultaneous_matches'] ?? min($tablesCount, $decksCount)),
                'decks_count' => $decksCount,
                'estimated_match_minutes' => (int) ($data['estimated_match_minutes'] ?? 30),
                'break_minutes' => (int) ($data['break_minutes'] ?? 5),
                'judges_available' => (int) ($data['judges_available'] ?? 1),
                'version' => 1,
            ]);

            if ($owner !== null) {
                TournamentMember::query()->create([
                    'tournament_id' => $tournament->id,
                    'user_id' => $owner->id,
                    'display_name' => $owner->name,
                    'role' => TournamentRole::Owner,
                    'permissions' => TournamentRole::Owner->defaultPermissions(),
                    'is_active' => true,
                ]);
            }

            $this->saveRules($tournament, $data['rules'] ?? [], $owner);
            $this->syncTablesCount($tournament, $tablesCount);

            $this->audit->log(
                action: 'tournament_created',
                tournament: $tournament,
                actor: $owner,
                actorName: $owner?->name ?? 'Organizador Rápido',
                subjectType: Tournament::class,
                subjectId: $tournament->id,
                newValues: ['name' => $tournament->name, 'format' => $tournament->format->value],
            );

            return [
                'tournament' => $tournament,
                'guest_recovery_token' => $guestToken,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $rulesInput
     */
    public function saveRules(Tournament $tournament, array $rulesInput, ?User $actor = null): TournamentRule
    {
        $defaults = config('b40.default_rules');
        $merged = array_merge($defaults, $rulesInput);

        $bestOf = max(1, (int) ($merged['best_of'] ?? 3));
        $chicasToWin = (int) ceil($bestOf / 2);

        $latestVersion = (int) ($tournament->rules()->max('version') ?? 0);

        $rule = TournamentRule::query()->create([
            'tournament_id' => $tournament->id,
            'version' => $latestVersion + 1,
            'target_points' => max(10, (int) $merged['target_points']),
            'chicas_to_win' => $chicasToWin,
            'best_of' => $bestOf,
            'phase_rules' => $merged['phase_rules'] ?? null,
            'caida_points' => max(1, (int) $merged['caida_points']),
            'limpia_points' => max(1, (int) $merged['limpia_points']),
            'caida_y_limpia_points' => max(1, (int) $merged['caida_y_limpia_points']),
            'ronda_points' => max(1, (int) $merged['ronda_points']),
            'ronda_four_cards_points' => max(1, (int) $merged['ronda_four_cards_points']),
            'ronda_disabled_from_points' => $merged['ronda_disabled_from_points'] !== null ? (int) $merged['ronda_disabled_from_points'] : null,
            'carton_enabled' => (bool) $merged['carton_enabled'],
            'carton_min_cards' => max(10, (int) $merged['carton_min_cards']),
            'carton_base_points' => max(1, (int) $merged['carton_base_points']),
            'carton_step_points' => max(1, (int) $merged['carton_step_points']),
            'rule_38_only_caida' => (bool) $merged['rule_38_only_caida'],
            'allow_overflow_from_36' => (bool) $merged['allow_overflow_from_36'],
            'zapatero_enabled' => (bool) $merged['zapatero_enabled'],
            'zapatero_points_threshold' => max(0, (int) $merged['zapatero_points_threshold']),
            'penalties_enabled' => (bool) $merged['penalties_enabled'],
            'default_scoring_mode' => in_array($merged['default_scoring_mode'], ['regulatory', 'quick'], true) ? $merged['default_scoring_mode'] : 'regulatory',
            'require_confirmation' => (bool) $merged['require_confirmation'],
            'tiebreakers' => $merged['tiebreakers'] ?? $defaults['tiebreakers'],
            'special_rules' => $merged['special_rules'] ?? null,
            'snapshot_json' => $merged,
        ]);

        $tournament->bumpVersion();

        return $rule;
    }

    public function syncTablesCount(Tournament $tournament, int $count): void
    {
        $count = max(1, min((int) config('b40.limits.max_tables', 128), $count));

        $existing = $tournament->tables()->orderBy('table_number')->get()->keyBy('table_number');

        for ($i = 1; $i <= $count; $i++) {
            if (! $existing->has($i)) {
                TournamentTable::query()->create([
                    'tournament_id' => $tournament->id,
                    'table_number' => $i,
                    'name' => "Mesa {$i}",
                    'status' => TableStatus::Available,
                ]);
            }
        }

        // Remove extra available unused tables if reduced before start
        if ($tournament->status === TournamentStatus::Draft) {
            TournamentTable::query()
                ->where('tournament_id', $tournament->id)
                ->where('table_number', '>', $count)
                ->where('status', TableStatus::Available->value)
                ->delete();
        }
    }

    /**
     * Register a new pair (2 players) into the tournament, supporting auto-naming and duplicate-name warnings.
     *
     * @return array{team: Team, warnings: list<string>}
     */
    public function addTeam(
        Tournament $tournament,
        string $player1Name,
        string $player2Name,
        ?string $customTeamName = null,
        ?string $color = null,
        ?User $actor = null,
    ): array {
        $p1 = trim($player1Name);
        $p2 = trim($player2Name);

        if ($p1 === '' || $p2 === '') {
            throw new RuntimeException('Debes ingresar el nombre o apodo de ambos integrantes de la pareja.');
        }

        $maxTeams = (int) config('b40.limits.max_teams', 256);
        if ($tournament->teams()->count() >= $maxTeams) {
            throw new RuntimeException("Se alcanzó el límite máximo de {$maxTeams} parejas.");
        }

        $warnings = [];

        return DB::transaction(function () use ($tournament, $p1, $p2, $customTeamName, $color, $actor, &$warnings): array {
            $nextNumber = $tournament->teams()->count() + 1;
            $code = 'P'.str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
            while ($tournament->teams()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = 'P'.str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT);
            }

            $isAuto = $customTeamName === null || trim($customTeamName) === '';
            $teamName = $isAuto ? "{$p1} y {$p2}" : trim($customTeamName);

            $dup1 = Player::query()->where('tournament_id', $tournament->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($p1)])->exists();
            $dup2 = Player::query()->where('tournament_id', $tournament->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($p2)])->exists();

            if ($dup1) {
                $warnings[] = "Ya existe un jugador registrado llamado \"{$p1}\". Se registró igualmente; considera distinguirlos con un apodo.";
            }
            if ($dup2) {
                $warnings[] = "Ya existe un jugador registrado llamado \"{$p2}\". Se registró igualmente; considera distinguirlos con un apodo.";
            }

            $player1 = Player::query()->create([
                'tournament_id' => $tournament->id,
                'name' => $p1,
                'is_duplicate_name_warned' => $dup1,
            ]);
            $player2 = Player::query()->create([
                'tournament_id' => $tournament->id,
                'name' => $p2,
                'is_duplicate_name_warned' => $dup2,
            ]);

            $team = Team::query()->create([
                'tournament_id' => $tournament->id,
                'code' => $code,
                'name' => $teamName,
                'is_auto_named' => $isAuto,
                'color' => $color ?: '#16583D',
                'status' => 'active',
            ]);

            TeamPlayer::query()->create(['team_id' => $team->id, 'player_id' => $player1->id, 'slot' => 1]);
            TeamPlayer::query()->create(['team_id' => $team->id, 'player_id' => $player2->id, 'slot' => 2]);

            $tournament->bumpVersion();

            $this->audit->log(
                action: 'team_registered',
                tournament: $tournament,
                actor: $actor,
                subjectType: Team::class,
                subjectId: $team->id,
                newValues: ['name' => $team->name, 'players' => [$p1, $p2]],
            );

            return ['team' => $team->load('players'), 'warnings' => $warnings];
        });
    }

    /**
     * Bulk import teams from plain text lines ("Jugador 1, Jugador 2[, Nombre Equipo]") or CSV.
     *
     * @return array{imported: int, warnings: list<string>, errors: list<string>}
     */
    public function importTeamsFromText(Tournament $tournament, string $rawText, ?User $actor = null): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawText)) ?: [];
        $imported = 0;
        $warnings = [];
        $errors = [];

        foreach ($lines as $idx => $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            // Skip CSV header if detected
            if ($idx === 0 && str_contains(mb_strtolower($trimmed), 'jugador 1')) {
                continue;
            }

            $parts = str_contains($trimmed, ';')
                ? str_getcsv($trimmed, ';')
                : (str_contains($trimmed, ',') ? str_getcsv($trimmed, ',') : preg_split('/\s+(?:y|&|-|\/)\s+/iu', $trimmed));

            $parts = array_values(array_filter(array_map('trim', $parts ?: []), fn (string $v): bool => $v !== ''));

            if (count($parts) < 2) {
                $errors[] = 'Línea '.($idx + 1).": formato no reconocido (\"{$trimmed}\"). Usa \"Jugador 1, Jugador 2\".";

                continue;
            }

            $res = $this->addTeam($tournament, $parts[0], $parts[1], $parts[2] ?? null, null, $actor);
            $imported++;
            $warnings = array_merge($warnings, $res['warnings']);
        }

        return [
            'imported' => $imported,
            'warnings' => $warnings,
            'errors' => $errors,
        ];
    }

    public function startTournament(Tournament $tournament, ?User $actor = null, ?string $seed = null): Tournament
    {
        $activeCount = $tournament->teams()->where('status', 'active')->count();
        if ($activeCount < 2) {
            throw new RuntimeException('Se necesitan al menos 2 parejas activas para iniciar el campeonato.');
        }

        if ($tournament->matches()->count() === 0) {
            $plan = $this->bracketGenerator->preview($tournament, $seed);
            $this->bracketGenerator->persistPlan($tournament, $plan, $actor);
        }

        $tournament->update([
            'status' => TournamentStatus::InProgress,
            'started_at' => $tournament->started_at ?? now()->utc(),
            'version' => $tournament->version + 1,
        ]);

        $this->audit->log(
            action: 'tournament_started',
            tournament: $tournament,
            actor: $actor,
            subjectType: Tournament::class,
            subjectId: $tournament->id,
        );

        return $tournament->fresh();
    }

    public function duplicateConfiguration(Tournament $source, User $newOwner, ?string $newName = null): Tournament
    {
        $result = $this->createTournament([
            'name' => $newName ?: $source->name.' (Copia)',
            'description' => $source->description,
            'venue' => $source->venue,
            'visibility' => $source->visibility,
            'format' => $source->format,
            'format_config' => $source->format_config,
            'tables_count' => max(1, $source->tables()->count()),
            'decks_count' => $source->decks_count,
            'max_simultaneous_matches' => $source->max_simultaneous_matches,
            'estimated_match_minutes' => $source->estimated_match_minutes,
            'break_minutes' => $source->break_minutes,
            'judges_available' => $source->judges_available,
            'rules' => $source->activeRule?->snapshot_json ?? [],
        ], $newOwner);

        return $result['tournament'];
    }
}
