<?php

namespace App\Http\Controllers;

use App\Enums\TournamentStatus;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\Security\TournamentPermissionService;
use App\Services\Tournament\TournamentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly TournamentService $tournamentService,
    ) {}

    public function store(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_teams', $request->user(), null, $request);

        if ($tournament->status !== TournamentStatus::Draft && $tournament->matches()->exists()) {
            return back()->withErrors(['teams' => 'No se pueden añadir parejas después de haber iniciado las llaves oficiales.']);
        }

        $validated = $request->validate([
            'player_1' => ['required', 'string', 'min:2', 'max:120'],
            'player_2' => ['required', 'string', 'min:2', 'max:120'],
            'team_name' => ['nullable', 'string', 'max:140'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], [
            'player_1.required' => 'Ingresa el nombre del Integrante 1.',
            'player_2.required' => 'Ingresa el nombre del Integrante 2.',
        ]);

        $res = $this->tournamentService->addTeam(
            $tournament,
            $validated['player_1'],
            $validated['player_2'],
            $validated['team_name'] ?? null,
            $validated['color'] ?? null,
            $request->user(),
        );

        $redirect = back()->with('status', "Pareja \"{$res['team']->name}\" registrada.");
        if ($res['warnings'] !== []) {
            $redirect->with('warnings', $res['warnings']);
        }

        return $redirect;
    }

    public function import(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_teams', $request->user(), null, $request);

        $raw = (string) $request->input('bulk_text', '');
        if ($request->hasFile('csv_file')) {
            $request->validate(['csv_file' => ['file', 'mimes:csv,txt', 'max:512']]);
            $raw = (string) file_get_contents($request->file('csv_file')->getRealPath());
        }

        if (trim($raw) === '') {
            return back()->withErrors(['bulk_text' => 'Pega un listado de parejas o selecciona un archivo CSV.']);
        }

        $summary = $this->tournamentService->importTeamsFromText($tournament, $raw, $request->user());

        $redirect = back()->with('status', "Se importaron {$summary['imported']} parejas correctamente.");
        if ($summary['warnings'] !== []) {
            $redirect->with('warnings', $summary['warnings']);
        }
        if ($summary['errors'] !== []) {
            $redirect->withErrors(['bulk_text' => implode(' ', $summary['errors'])]);
        }

        return $redirect;
    }

    public function destroy(Request $request, Tournament $tournament, Team $team): RedirectResponse
    {
        $this->permissions->authorize($tournament, 'manage_teams', $request->user(), null, $request);

        if ($team->tournament_id !== $tournament->id) {
            abort(404);
        }

        if ($tournament->status !== TournamentStatus::Draft && $tournament->matches()->exists()) {
            return back()->withErrors(['teams' => 'Las parejas no pueden eliminarse una vez generados los enfrentamientos activos.']);
        }

        $name = $team->name;
        $team->players()->detach();
        $team->delete();
        $tournament->bumpVersion();

        return back()->with('status', "Pareja \"{$name}\" eliminada.");
    }
}
