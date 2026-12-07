<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Services\Security\TournamentPermissionService;
use App\Services\Tournament\BracketEditorService;
use App\Services\Tournament\BracketGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class BracketController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly BracketGenerator $generator,
        private readonly BracketEditorService $editor,
    ) {}

    public function regenerate(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        try {
            $seed = $request->input('draw_seed');
            $plan = $this->generator->preview($tournament, is_string($seed) && trim($seed) !== '' ? trim($seed) : null);
            $this->generator->persistPlan($tournament, $plan, $request->user());

            return back()->with('status', "Llaves regeneradas con semilla {$plan->seed}.");
        } catch (Throwable $e) {
            return back()->withErrors(['brackets' => $e->getMessage()]);
        }
    }

    public function previewLockReorganization(Request $request, Tournament $tournament): JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        $validated = $request->validate([
            'locked_pairs' => ['required', 'array', 'min:1'],
            'locked_pairs.*.team_a_id' => ['required', 'integer'],
            'locked_pairs.*.team_b_id' => ['required', 'integer'],
            'locked_pairs.*.table_id' => ['nullable', 'integer'],
        ]);

        $preview = $this->editor->previewLockedReorganization($tournament, $validated['locked_pairs']);

        return response()->json($preview, $preview['valid'] ? 200 : 422);
    }

    public function applyLockReorganization(Request $request, Tournament $tournament): RedirectResponse|JsonResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        $validated = $request->validate([
            'locked_pairs' => ['required', 'array', 'min:1'],
            'locked_pairs.*.team_a_id' => ['required', 'integer'],
            'locked_pairs.*.team_b_id' => ['required', 'integer'],
            'locked_pairs.*.table_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $res = $this->editor->applyLockedReorganization(
                $tournament,
                $validated['locked_pairs'],
                $request->user(),
                (string) ($validated['reason'] ?? 'Ajuste de partidas físicas ya iniciadas'),
            );

            if ($request->expectsJson()) {
                return response()->json(['applied' => true, 'result' => $res]);
            }

            return back()->with('status', 'Llaves reorganizadas preservando los enfrentamientos bloqueados.');
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['applied' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['brackets' => $e->getMessage()]);
        }
    }

    public function swap(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_brackets', $request->user(), null, $request);

        $validated = $request->validate([
            'match_1_id' => ['required', 'integer'],
            'slot_1' => ['required', 'in:team_a,team_b'],
            'match_2_id' => ['required', 'integer'],
            'slot_2' => ['required', 'in:team_a,team_b'],
        ]);

        $m1 = TournamentMatch::query()->where('tournament_id', $tournament->id)->findOrFail((int) $validated['match_1_id']);
        $m2 = TournamentMatch::query()->where('tournament_id', $tournament->id)->findOrFail((int) $validated['match_2_id']);

        try {
            $this->editor->swapTeams($tournament, $m1, $validated['slot_1'], $m2, $validated['slot_2'], $request->user());

            return back()->with('status', 'Posiciones intercambiadas correctamente.');
        } catch (Throwable $e) {
            return back()->withErrors(['brackets' => $e->getMessage()]);
        }
    }
}
