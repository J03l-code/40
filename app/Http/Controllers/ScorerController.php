<?php

namespace App\Http\Controllers;

use App\Enums\ScoreEventType;
use App\Exceptions\ScoringConflictException;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Services\Scoring\MatchResultService;
use App\Services\Scoring\ScoringService;
use App\Services\Security\TournamentPermissionService;
use App\Services\Tournament\MatchScheduler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ScorerController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly ScoringService $scoring,
        private readonly MatchResultService $resultService,
        private readonly MatchScheduler $scheduler,
    ) {}

    public function show(Request $request, Tournament $tournament, TournamentMatch $match): View
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $member = $this->permissions->authorize($tournament, 'score_matches', $request->user(), $match, $request);

        $activeGame = $match->is_bye ? null : $this->scoring->ensureActiveGame($match);
        $match->load(['teamA.players', 'teamB.players', 'table', 'round', 'games', 'scoreEvents.team', 'winner']);
        $tournament->load('activeRule');

        $canCorrect = $this->permissions->hasPermission($tournament, 'correct_results', $request->user(), $match, $request);

        return view('scorer.show', [
            'tournament' => $tournament,
            'match' => $match,
            'activeGame' => $activeGame,
            'rule' => $tournament->activeRule,
            'member' => $member,
            'canCorrect' => $canCorrect,
        ]);
    }

    public function record(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse|RedirectResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $member = $this->permissions->authorize($tournament, 'score_matches', $request->user(), $match, $request);

        $validated = $request->validate([
            'team_id' => ['required', 'integer'],
            'event_type' => ['required', 'string'],
            'custom_points' => ['nullable', 'integer', 'min:1', 'max:40'],
            'cards_count' => ['nullable', 'integer', 'min:10', 'max:40'],
            'operation_uuid' => ['nullable', 'string', 'max:64'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
            'scoring_mode' => ['nullable', 'in:regulatory,quick'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $eventType = ScoreEventType::from($validated['event_type']);
            $metadata = [];
            if (isset($validated['cards_count'])) {
                $metadata['cards_count'] = (int) $validated['cards_count'];
            }

            $res = $this->scoring->recordEvent(
                match: $match,
                teamId: (int) $validated['team_id'],
                eventType: $eventType,
                customPoints: isset($validated['custom_points']) ? (int) $validated['custom_points'] : null,
                operationUuid: $validated['operation_uuid'] ?? null,
                expectedVersion: isset($validated['expected_version']) ? (int) $validated['expected_version'] : null,
                actor: $request->user(),
                memberId: $member->id,
                scoringMode: $validated['scoring_mode'] ?? null,
                reason: $validated['reason'] ?? null,
                metadata: $metadata,
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'idempotent_replay' => $res['idempotent_replay'] ?? false,
                    'chica_closed' => $res['chica_closed'] ?? false,
                    'match_completed' => $res['match_completed'] ?? false,
                    'match' => $this->serializeMatchState($res['match']),
                ]);
            }

            return back()->with('status', 'Anotación registrada.');
        } catch (ScoringConflictException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'conflict' => true,
                    'message' => $e->getMessage(),
                    'server_state' => $e->serverState,
                ], 409);
            }

            return back()->withErrors(['scorer' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['scorer' => $e->getMessage()]);
        }
    }

    public function undo(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse|RedirectResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $this->permissions->authorize($tournament, 'score_matches', $request->user(), $match, $request);

        try {
            $res = $this->scoring->undoLastEvent($match, $request->user(), (string) $request->input('reason', 'Deshacer última anotación'));

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'match' => $this->serializeMatchState($res['match']),
                ]);
            }

            return back()->with('status', 'Última anotación revertida.');
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['scorer' => $e->getMessage()]);
        }
    }

    public function recordFinal(Request $request, Tournament $tournament, TournamentMatch $match): RedirectResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $member = $this->permissions->authorize($tournament, 'score_matches', $request->user(), $match, $request);

        $validated = $request->validate([
            'winner_team_id' => ['required', 'integer'],
            'team_a_points' => ['nullable', 'integer', 'min:0', 'max:200'],
            'team_b_points' => ['nullable', 'integer', 'min:0', 'max:200'],
            'team_a_chicas' => ['nullable', 'integer', 'min:0', 'max:10'],
            'team_b_chicas' => ['nullable', 'integer', 'min:0', 'max:10'],
            'finalize_full_match' => ['nullable', 'boolean'],
        ]);

        try {
            $res = $this->scoring->recordFinalResult(
                match: $match,
                winnerTeamId: (int) $validated['winner_team_id'],
                teamAPoints: (int) ($validated['team_a_points'] ?? 0),
                teamBPoints: (int) ($validated['team_b_points'] ?? 0),
                teamAChicas: isset($validated['team_a_chicas']) ? (int) $validated['team_a_chicas'] : null,
                teamBChicas: isset($validated['team_b_chicas']) ? (int) $validated['team_b_chicas'] : null,
                finalizeFullMatch: $request->boolean('finalize_full_match', true),
                actor: $request->user(),
                memberId: $member->id,
            );

            if (! empty($res['match_completed'])) {
                $nextAssigned = $this->scheduler->autoAssignAvailableTables($tournament->fresh(), $request->user(), markInPlay: true);
                $nextNote = '';
                if ($nextAssigned !== []) {
                    $nm = $nextAssigned[0];
                    $nextNote = " Siguiente en {$nm->table?->name}: {$nm->teamA?->name} vs {$nm->teamB?->name}.";
                }

                return redirect()->route('tournaments.show', $tournament)
                    ->with('status', '¡Resultado guardado! El ganador avanzó automáticamente.'.$nextNote);
            }

            return back()->with('status', 'Juego guardado. Ya pueden anotar el siguiente juego.');
        } catch (Throwable $e) {
            return back()->withErrors(['scorer' => $e->getMessage()]);
        }
    }

    public function quickWinner(Request $request, Tournament $tournament, TournamentMatch $match): RedirectResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $member = $this->permissions->authorize($tournament, 'score_matches', $request->user(), $match, $request);

        $validated = $request->validate([
            'winner_team_id' => ['required', 'integer'],
            'team_a_points' => ['nullable', 'integer', 'min:0', 'max:200'],
            'team_b_points' => ['nullable', 'integer', 'min:0', 'max:200'],
            'team_a_chicas' => ['nullable', 'integer', 'min:0', 'max:10'],
            'team_b_chicas' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        try {
            $winnerId = (int) $validated['winner_team_id'];
            $isA = ($winnerId === $match->team_a_id);
            $ptsA = isset($validated['team_a_points']) ? (int) $validated['team_a_points'] : ($isA ? 40 : 0);
            $ptsB = isset($validated['team_b_points']) ? (int) $validated['team_b_points'] : ($isA ? 0 : 40);
            $chA = isset($validated['team_a_chicas']) ? (int) $validated['team_a_chicas'] : ($isA ? $match->chicas_to_win : 0);
            $chB = isset($validated['team_b_chicas']) ? (int) $validated['team_b_chicas'] : ($isA ? 0 : $match->chicas_to_win);

            $this->scoring->recordFinalResult(
                match: $match,
                winnerTeamId: $winnerId,
                teamAPoints: $ptsA,
                teamBPoints: $ptsB,
                teamAChicas: $chA,
                teamBChicas: $chB,
                finalizeFullMatch: true,
                actor: $request->user(),
                memberId: $member->id,
            );

            $nextAssigned = $this->scheduler->autoAssignAvailableTables($tournament->fresh(), $request->user(), markInPlay: true);
            $winnerName = $isA ? $match->teamA?->name : $match->teamB?->name;
            $msg = "¡Ganó {$winnerName}!";
            if ($nextAssigned !== []) {
                $nm = $nextAssigned[0];
                $msg .= " Siguiente turno en {$nm->table?->name}: {$nm->teamA?->name} vs {$nm->teamB?->name}.";
            }

            return redirect()->route('tournaments.show', $tournament)->with('status', $msg);
        } catch (Throwable $e) {
            return back()->withErrors(['scorer' => $e->getMessage()]);
        }
    }

    public function confirm(Request $request, Tournament $tournament, TournamentMatch $match): RedirectResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $this->permissions->authorize($tournament, 'confirm_results', $request->user(), $match, $request);

        if ($match->winner_team_id === null) {
            return back()->withErrors(['scorer' => 'Aún no existe un ganador definido para confirmar.']);
        }

        $this->resultService->finalizeMatch($match, $match->winner_team_id, $request->user(), $match->is_walkover, bypassConfirmation: true);

        return back()->with('status', 'Resultado confirmado oficialmente y llaves actualizadas.');
    }

    public function correct(Request $request, Tournament $tournament, TournamentMatch $match): RedirectResponse
    {
        if ($match->tournament_id !== $tournament->id) {
            abort(404);
        }

        $this->permissions->authorize($tournament, 'correct_results', $request->user(), $match, $request);

        $validated = $request->validate([
            'winner_team_id' => ['required', 'integer'],
            'team_a_chicas' => ['required', 'integer', 'min:0', 'max:10'],
            'team_b_chicas' => ['required', 'integer', 'min:0', 'max:10'],
            'reason' => ['required', 'string', 'min:4', 'max:255'],
            'invalidate_downstream' => ['nullable', 'boolean'],
        ]);

        try {
            $res = $this->scoring->correctCompletedMatchResult(
                match: $match,
                newWinnerTeamId: (int) $validated['winner_team_id'],
                newTeamAChicas: (int) $validated['team_a_chicas'],
                newTeamBChicas: (int) $validated['team_b_chicas'],
                reason: $validated['reason'],
                actor: $request->user(),
                invalidateStartedDownstream: $request->boolean('invalidate_downstream'),
            );

            if (! empty($res['requires_confirmation'])) {
                return back()
                    ->with('correction_affected', $res['affected_matches'])
                    ->withErrors(['correction' => $res['message']]);
            }

            return back()->with('status', 'Resultado corregido con auditoría y dependencias actualizadas.');
        } catch (Throwable $e) {
            return back()->withErrors(['correction' => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMatchState(TournamentMatch $match): array
    {
        $match->loadMissing(['games', 'scoreEvents.team', 'teamA', 'teamB', 'winner', 'table']);
        $activeGame = $match->games->where('status', 'in_progress')->sortBy('game_number')->first();

        return [
            'id' => $match->id,
            'version' => $match->version,
            'status' => $match->status->value,
            'status_label' => $match->status->label(),
            'team_a_id' => $match->team_a_id,
            'team_b_id' => $match->team_b_id,
            'team_a_name' => $match->teamA?->name,
            'team_b_name' => $match->teamB?->name,
            'team_a_chicas' => $match->team_a_chicas,
            'team_b_chicas' => $match->team_b_chicas,
            'chicas_to_win' => $match->chicas_to_win,
            'winner_team_id' => $match->winner_team_id,
            'winner_name' => $match->winner?->name,
            'active_game' => $activeGame ? [
                'id' => $activeGame->id,
                'game_number' => $activeGame->game_number,
                'team_a_points' => $activeGame->team_a_points,
                'team_b_points' => $activeGame->team_b_points,
                'version' => $activeGame->version,
            ] : null,
            'games' => $match->games->where('status', '!=', 'voided')->values()->map(fn ($g): array => [
                'game_number' => $g->game_number,
                'team_a_points' => $g->team_a_points,
                'team_b_points' => $g->team_b_points,
                'status' => $g->status,
                'is_zapatero' => $g->is_zapatero,
                'winner_team_id' => $g->winner_team_id,
            ])->all(),
            'recent_events' => $match->scoreEvents->sortByDesc('id')->take(12)->values()->map(fn ($e): array => [
                'id' => $e->id,
                'team_name' => $e->team?->name,
                'event_type' => $e->event_type->label(),
                'points_delta' => $e->points_delta,
                'score_after' => "{$e->team_a_score_after} - {$e->team_b_score_after}",
                'is_reversed' => $e->is_reversed,
                'time' => ec_datetime($e->created_at, 'H:i:s'),
            ])->all(),
        ];
    }
}
