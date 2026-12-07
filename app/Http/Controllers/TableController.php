<?php

namespace App\Http\Controllers;

use App\Enums\TableStatus;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentTable;
use App\Services\Security\TournamentPermissionService;
use App\Services\Tournament\MatchScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class TableController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly MatchScheduler $scheduler,
    ) {}

    public function store(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tables', $request->user(), null, $request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        $nextNum = (int) ($tournament->tables()->max('table_number') ?? 0) + 1;
        TournamentTable::query()->create([
            'tournament_id' => $tournament->id,
            'table_number' => $nextNum,
            'name' => trim($validated['name']),
            'status' => TableStatus::Available,
        ]);
        $tournament->bumpVersion();

        return back()->with('status', "Mesa \"{$validated['name']}\" agregada.");
    }

    public function updateStatus(Request $request, Tournament $tournament, TournamentTable $table): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tables', $request->user(), null, $request);

        if ($table->tournament_id !== $tournament->id) {
            abort(404);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:available,paused,out_of_service'],
        ]);

        if ($table->status === TableStatus::InPlay) {
            return back()->withErrors(['tables' => 'No puedes deshabilitar una mesa mientras tiene una partida en curso.']);
        }

        $table->update(['status' => TableStatus::from($validated['status'])]);
        $tournament->bumpVersion();

        return back()->with('status', "Estado de {$table->name} actualizado.");
    }

    public function assignMatch(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tables', $request->user(), null, $request);

        $validated = $request->validate([
            'match_id' => ['required', 'integer'],
            'table_id' => ['required', 'integer'],
            'mark_in_play' => ['nullable', 'boolean'],
        ]);

        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->findOrFail((int) $validated['match_id']);
        $table = TournamentTable::query()->where('tournament_id', $tournament->id)->findOrFail((int) $validated['table_id']);

        try {
            $this->scheduler->assignTable($tournament, $match, $table, $request->user(), $request->boolean('mark_in_play', true));

            return back()->with('status', "Partida #{$match->match_number} asignada a {$table->name}.");
        } catch (Throwable $e) {
            return back()->withErrors(['tables' => $e->getMessage()]);
        }
    }

    public function autoAssign(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_tables', $request->user(), null, $request);

        $assigned = $this->scheduler->autoAssignAvailableTables($tournament, $request->user(), markInPlay: true);
        $count = count($assigned);

        return back()->with('status', $count > 0 ? "Se asignaron {$count} mesas disponibles automáticamente." : 'No hay mesas o partidas compatibles disponibles para asignar.');
    }
}
