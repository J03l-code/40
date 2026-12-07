<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Services\Export\TournamentExportService;
use App\Services\Security\TournamentPermissionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExportController extends Controller
{
    public function __construct(
        private readonly TournamentPermissionService $permissions,
        private readonly TournamentExportService $exporter,
    ) {}

    public function csv(Request $request, Tournament $tournament)
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $section = (string) $request->query('seccion', 'all');
        if (! in_array($section, ['all', 'teams', 'standings', 'matches'], true)) {
            $section = 'all';
        }

        return $this->exporter->exportCsv($tournament, $section);
    }

    public function xlsx(Request $request, Tournament $tournament)
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        return $this->exporter->exportXlsx($tournament);
    }

    public function pdfSummary(Request $request, Tournament $tournament)
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        return $this->exporter->exportPdfSummary($tournament);
    }

    public function certificatePdf(Request $request, Tournament $tournament, string $place = 'champion')
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        if (! in_array($place, ['champion', 'runner_up', 'third_place'], true)) {
            $place = 'champion';
        }

        return $this->exporter->exportCertificatePdf($tournament, $place);
    }

    public function printable(Request $request, Tournament $tournament): View
    {
        if (! $this->permissions->canView($tournament, $request->user(), $request)) {
            abort(403);
        }

        $tournament->load([
            'activeRule',
            'teams.players',
            'rounds.matches.teamA',
            'rounds.matches.teamB',
            'rounds.matches.winner',
            'rounds.matches.table',
            'standings.team',
            'championTeam',
            'runnerUpTeam',
        ]);

        return view('exports.printable', [
            'tournament' => $tournament,
        ]);
    }
}
