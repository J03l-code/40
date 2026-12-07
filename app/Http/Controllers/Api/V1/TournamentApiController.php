<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ScoreEventType;
use App\Enums\TournamentFormat;
use App\Enums\TournamentVisibility;
use App\Exceptions\ScoringConflictException;
use App\Http\Controllers\Controller;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentTable;
use App\Services\Export\TournamentExportService;
use App\Services\Scoring\MatchResultService;
use App\Services\Scoring\ScoringService;
use App\Services\Security\TournamentPermissionService;
use App\Services\Tournament\BracketEditorService;
use App\Services\Tournament\BracketGenerator;
use App\Services\Tournament\MatchScheduler;
use App\Services\Tournament\TournamentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Throwable;

class TournamentApiController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly TournamentService $tournamentService,
        private readonly BracketGenerator $bracketGenerator,
        private readonly BracketEditorService $bracketEditor,
        private readonly MatchScheduler $scheduler,
        private readonly ScoringService $scoring,
        private readonly MatchResultService $resultService,
        private readonly TournamentExportService $exporter,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'event_date' => ['nullable', 'date'],
            'venue' => ['nullable', 'string', 'max:160'],
            'visibility' => ['nullable', Rule::in(['public', 'unlisted', 'private'])],
            'format' => ['nullable', Rule::in(array_column(TournamentFormat::cases(), 'value'))],
            'tables_count' => ['nullable', 'integer', 'min:1', 'max:128'],
            'decks_count' => ['nullable', 'integer', 'min:1', 'max:128'],
            'rules' => ['nullable', 'array'],
        ]);

        $res = $this->tournamentService->createTournament([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'event_date' => $validated['event_date'] ?? now()->toDateString(),
            'venue' => $validated['venue'] ?? null,
            'visibility' => TournamentVisibility::from($validated['visibility'] ?? 'public'),
            'format' => TournamentFormat::from($validated['format'] ?? 'single_elimination'),
            'tables_count' => (int) ($validated['tables_count'] ?? 2),
            'decks_count' => (int) ($validated['decks_count'] ?? ($validated['tables_count'] ?? 2)),
            'rules' => $validated['rules'] ?? [],
        ], $request->user());

        /** @var Tournament $tournament */
        $tournament = $res['tournament'];

        if ($res['guest_recovery_token'] !== null && $request->hasSession()) {
            $guestTokens = (array) $request->session()->get('b40_guest_tournaments', []);
            $guestTokens[$tournament->id] = $res['guest_recovery_token'];
            $request->session()->put('b40_guest_tournaments', $guestTokens);
        }

        return response()->json([
            'data' => $tournament->load(['activeRule', 'tables']),
            'guest_recovery_token' => $res['guest_recovery_token'],
        ], 201);
    }

    public function show(Request $request, Tournament $tournament): JsonResponse
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            return response()->json(['message' => 'No autorizado para ver este torneo.'], 403);
        }

        $tournament->load(['activeRule', 'teams.players', 'tables', 'championTeam', 'runnerUpTeam']);

        return response()->json(['data' => $tournament]);
    }

    public function update(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'venue' => ['nullable', 'string', 'max:160'],
            'visibility' => ['sometimes', Rule::in(['public', 'unlisted', 'private'])],
        ]);

        $tournament->update($validated);
        $tournament->bumpVersion();

        return response()->json(['data' => $tournament->fresh()]);
    }

    public function addTeam(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_teams', $request->user(), null, $request);

        $validated = $request->validate([
            'player_1' => ['required', 'string', 'min:2', 'max:120'],
            'player_2' => ['required', 'string', 'min:2', 'max:120'],
            'team_name' => ['nullable', 'string', 'max:140'],
            'color' => ['nullable', 'string', 'max:7'],
        ]);

        $res = $this->tournamentService->addTeam(
            $tournament,
            $validated['player_1'],
            $validated['player_2'],
            $validated['team_name'] ?? null,
            $validated['color'] ?? null,
            $request->user(),
        );

        return response()->json(['data' => $res['team'], 'warnings' => $res['warnings']], 201);
    }

    public function importTeams(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_teams', $request->user(), null, $request);

        $validated = $request->validate([
            'raw_text' => ['required', 'string', 'min:3'],
        ]);

        $summary = $this->tournamentService->importTeamsFromText($tournament, $validated['raw_text'], $request->user());

        return response()->json(['data' => $summary]);
    }

    public function previewBrackets(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        $plan = $this->bracketGenerator->preview($tournament, $request->input('draw_seed'));

        return response()->json(['data' => $plan]);
    }

    public function confirmBrackets(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        $plan = $this->bracketGenerator->preview($tournament, $request->input('draw_seed'));
        $this->bracketGenerator->persistPlan($tournament, $plan, $request->user());

        return response()->json(['data' => $tournament->fresh(['rounds', 'matches'])]);
    }

    public function start(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $started = $this->tournamentService->startTournament($tournament, $request->user(), $request->input('draw_seed'));

        return response()->json(['data' => $started]);
    }

    public function matches(Request $request, Tournament $tournament): JsonResponse
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            return response()->json(['message' => 'No autorizado.'], 403);
        }

        $matches = $tournament->matches()
            ->with(['teamA', 'teamB', 'winner', 'table', 'round', 'games'])
            ->paginate(min(100, (int) $request->query('per_page', 50)));

        return response()->json($matches);
    }

    public function startMatch(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            return response()->json(['message' => 'El enfrentamiento no pertenece a este torneo.'], 404);
        }

        $this->permissions->authorize($tournament, 'manage_tables', $request->user(), $match, $request);

        $tableId = (int) $request->input('table_id', $match->table_id);
        $table = TournamentTable::query()->where('tournament_id', $tournament->id)->findOrFail($tableId);

        $updated = $this->scheduler->assignTable($tournament, $match, $table, $request->user(), markInPlay: true);

        return response()->json(['data' => $updated]);
    }

    public function scoreMatch(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            return response()->json(['message' => 'El enfrentamiento no pertenece a este torneo.'], 404);
        }

        $member = $this->permissions->authorize($tournament, 'score_matches', $request->user(), $match, $request);

        $validated = $request->validate([
            'team_id' => ['required', 'integer'],
            'event_type' => ['required', 'string'],
            'custom_points' => ['nullable', 'integer', 'min:1', 'max:40'],
            'operation_uuid' => ['required', 'string', 'max:64'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
            'scoring_mode' => ['nullable', 'in:regulatory,quick'],
        ]);

        try {
            $res = $this->scoring->recordEvent(
                match: $match,
                teamId: (int) $validated['team_id'],
                eventType: ScoreEventType::from($validated['event_type']),
                customPoints: isset($validated['custom_points']) ? (int) $validated['custom_points'] : null,
                operationUuid: $validated['operation_uuid'],
                expectedVersion: isset($validated['expected_version']) ? (int) $validated['expected_version'] : null,
                actor: $request->user(),
                memberId: $member->id,
                scoringMode: $validated['scoring_mode'] ?? null,
            );

            return response()->json(['data' => $res]);
        } catch (ScoringConflictException $e) {
            return response()->json(['conflict' => true, 'message' => $e->getMessage(), 'server_state' => $e->serverState], 409);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function correctMatch(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            return response()->json(['message' => 'El enfrentamiento no pertenece a este torneo.'], 404);
        }

        $this->permissions->authorize($tournament, 'correct_results', $request->user(), $match, $request);

        $validated = $request->validate([
            'winner_team_id' => ['required', 'integer'],
            'team_a_chicas' => ['required', 'integer', 'min:0'],
            'team_b_chicas' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:4'],
            'invalidate_downstream' => ['nullable', 'boolean'],
        ]);

        $res = $this->scoring->correctCompletedMatchResult(
            $match,
            (int) $validated['winner_team_id'],
            (int) $validated['team_a_chicas'],
            (int) $validated['team_b_chicas'],
            $validated['reason'],
            $request->user(),
            $request->boolean('invalidate_downstream'),
        );

        return response()->json(['data' => $res]);
    }

    public function confirmMatch(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            return response()->json(['message' => 'El enfrentamiento no pertenece a este torneo.'], 404);
        }

        $this->permissions->authorize($tournament, 'confirm_results', $request->user(), $match, $request);

        if ($match->winner_team_id === null) {
            return response()->json(['message' => 'No hay ganador definido aún.'], 422);
        }

        $finalized = $this->resultService->finalizeMatch($match, $match->winner_team_id, $request->user(), $match->is_walkover, bypassConfirmation: true);

        return response()->json(['data' => $finalized]);
    }

    public function standings(Request $request, Tournament $tournament): JsonResponse
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            return response()->json(['message' => 'No autorizado.'], 403);
        }

        $standings = $tournament->standings()->with(['team', 'group'])->orderBy('position')->get();

        return response()->json(['data' => $standings]);
    }

    public function assignTable(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_tables', $request->user(), null, $request);

        $validated = $request->validate([
            'match_id' => ['required', 'integer'],
            'table_id' => ['required', 'integer'],
            'mark_in_play' => ['nullable', 'boolean'],
        ]);

        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->findOrFail((int) $validated['match_id']);
        $table = TournamentTable::query()->where('tournament_id', $tournament->id)->findOrFail((int) $validated['table_id']);

        $assigned = $this->scheduler->assignTable($tournament, $match, $table, $request->user(), $request->boolean('mark_in_play', true));

        return response()->json(['data' => $assigned]);
    }

    public function reorganizePending(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        $validated = $request->validate([
            'locked_pairs' => ['required', 'array', 'min:1'],
            'locked_pairs.*.team_a_id' => ['required', 'integer'],
            'locked_pairs.*.team_b_id' => ['required', 'integer'],
            'locked_pairs.*.table_id' => ['nullable', 'integer'],
        ]);

        $res = $this->bracketEditor->applyLockedReorganization($tournament, $validated['locked_pairs'], $request->user());

        return response()->json(['data' => $res]);
    }

    /**
     * Lightweight adaptive polling endpoint with ETag / version short-circuiting!
     */
    public function updates(Request $request, Tournament $tournament): JsonResponse
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            return response()->json(['message' => 'No autorizado.'], 403);
        }

        $clientVersion = (int) $request->query('version', 0);
        $etag = '"b40-t'.$tournament->id.'-v'.$tournament->version.'"';

        if ($request->header('If-None-Match') === $etag || ($clientVersion > 0 && $clientVersion === (int) $tournament->version)) {
            return response()->json(['unchanged' => true, 'version' => $tournament->version], 304)
                ->header('ETag', $etag);
        }

        $payload = Cache::remember(
            "b40_updates_{$tournament->id}_v{$tournament->version}",
            now()->addSeconds(60),
            function () use ($tournament): array {
                $tournament->load([
                    'tables',
                    'matches.teamA',
                    'matches.teamB',
                    'matches.winner',
                    'matches.table',
                    'matches.round',
                    'matches.games',
                    'standings.team',
                    'championTeam',
                    'runnerUpTeam',
                ]);

                return [
                    'unchanged' => false,
                    'version' => $tournament->version,
                    'status' => $tournament->status->value,
                    'status_label' => $tournament->status->label(),
                    'progress_pct' => $tournament->progressPercentage(),
                    'champion' => $tournament->championTeam?->only(['id', 'name']),
                    'runner_up' => $tournament->runnerUpTeam?->only(['id', 'name']),
                    'tables' => $tournament->tables->map(fn ($t): array => [
                        'id' => $t->id,
                        'table_number' => $t->table_number,
                        'name' => $t->name,
                        'status' => $t->status->value,
                        'status_label' => $t->status->label(),
                    ])->values()->all(),
                    'matches' => $tournament->matches->map(function ($m): array {
                        $activeGame = $m->games->where('status', 'in_progress')->sortBy('game_number')->first();

                        return [
                            'id' => $m->id,
                            'match_number' => $m->match_number,
                            'round_name' => $m->round?->name,
                            'table_name' => $m->table?->name,
                            'status' => $m->status->value,
                            'status_label' => $m->status->label(),
                            'is_bye' => $m->is_bye,
                            'team_a_name' => $m->teamA?->name ?? 'Por definir',
                            'team_b_name' => $m->is_bye ? 'BYE' : ($m->teamB?->name ?? 'Por definir'),
                            'team_a_chicas' => $m->team_a_chicas,
                            'team_b_chicas' => $m->team_b_chicas,
                            'current_points_a' => $activeGame?->team_a_points ?? 0,
                            'current_points_b' => $activeGame?->team_b_points ?? 0,
                            'current_chica' => $activeGame?->game_number ?? 1,
                            'winner_name' => $m->winner?->name,
                            'version' => $m->version,
                        ];
                    })->values()->all(),
                    'standings' => $tournament->standings->map(fn ($s): array => [
                        'position' => $s->position,
                        'team_name' => $s->team?->name,
                        'played' => $s->played,
                        'won' => $s->won,
                        'lost' => $s->lost,
                        'chicas_won' => $s->chicas_won,
                        'chicas_lost' => $s->chicas_lost,
                        'points_diff' => $s->points_diff,
                    ])->values()->all(),
                ];
            }
        );

        return response()->json($payload)
            ->header('ETag', $etag)
            ->header('Cache-Control', 'no-cache, must-revalidate');
    }

    public function finish(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_tournament', $request->user(), null, $request);

        $this->resultService->evaluateTournamentCompletion($tournament, $request->user());

        return response()->json(['data' => $tournament->fresh(['championTeam', 'runnerUpTeam', 'thirdPlaceTeam'])]);
    }

    public function export(Request $request, Tournament $tournament)
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            return response()->json(['message' => 'No autorizado.'], 403);
        }

        $format = (string) $request->query('formato', 'csv');

        return match ($format) {
            'xlsx' => $this->exporter->exportXlsx($tournament),
            'pdf' => $this->exporter->exportPdfSummary($tournament),
            default => $this->exporter->exportCsv($tournament),
        };
    }
}
