<?php

namespace App\Services\Export;

use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentStanding;
use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TournamentExportService
{
    public function exportCsv(Tournament $tournament, string $section = 'all'): StreamedResponse
    {
        $filename = "{$tournament->slug}-{$section}.csv";

        return response()->streamDownload(function () use ($tournament, $section): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Microsoft Excel compatibility in Ecuador
            fwrite($out, "\xEF\xBB\xBF");

            if ($section === 'teams' || $section === 'all') {
                fputcsv($out, ['=== PAREJAS INSCRITAS ===']);
                fputcsv($out, ['Código', 'Pareja', 'Jugador 1', 'Jugador 2', 'Orden Sorteo', 'Estado']);
                foreach ($tournament->teams()->with('players')->orderBy('draw_seed_order')->get() as $team) {
                    $p1 = $team->players->get(0)?->name ?? '';
                    $p2 = $team->players->get(1)?->name ?? '';
                    fputcsv($out, [$team->code, $team->name, $p1, $p2, $team->draw_seed_order, $team->status]);
                }
                fputcsv($out, []);
            }

            if ($section === 'standings' || $section === 'all') {
                fputcsv($out, ['=== CLASIFICACIÓN OFICIAL ===']);
                fputcsv($out, ['Pos', 'Pareja', 'PJ', 'PG', 'PP', 'BYE', 'Chicas +', 'Chicas -', 'Pts +', 'Pts -', 'Dif Pts', '% Vict']);
                foreach ($tournament->standings()->with('team')->orderBy('position')->get() as $st) {
                    fputcsv($out, [
                        $st->position,
                        $st->team?->name ?? '—',
                        $st->played,
                        $st->won,
                        $st->lost,
                        $st->byes,
                        $st->chicas_won,
                        $st->chicas_lost,
                        $st->points_for,
                        $st->points_against,
                        $st->points_diff,
                        round($st->win_percentage * 100, 1).'%',
                    ]);
                }
                fputcsv($out, []);
            }

            if ($section === 'matches' || $section === 'all') {
                fputcsv($out, ['=== CALENDARIO Y RESULTADOS ===']);
                fputcsv($out, ['#', 'Fase', 'Mesa', 'Pareja A', 'Chicas A', 'Chicas B', 'Pareja B', 'Ganador', 'Estado']);
                foreach ($tournament->matches()->with(['round', 'table', 'teamA', 'teamB', 'winner'])->orderBy('match_number')->get() as $m) {
                    fputcsv($out, [
                        $m->match_number,
                        $m->round?->name ?? '—',
                        $m->table?->name ?? 'Por asignar',
                        $m->teamA?->name ?? 'Por definir',
                        $m->team_a_chicas,
                        $m->team_b_chicas,
                        $m->is_bye ? 'BYE (Pase directo)' : ($m->teamB?->name ?? 'Por definir'),
                        $m->winner?->name ?? '—',
                        $m->status->label(),
                    ]);
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportXlsx(Tournament $tournament): BinaryFileResponse
    {
        $tempDir = storage_path('app/private/exports');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $filePath = $tempDir.'/'.$tournament->slug.'-'.uniqid().'.xlsx';

        $writer = new Writer;
        $writer->openToFile($filePath);

        // Sheet 1: Resumen & Clasificación
        $sheet1 = $writer->getCurrentSheet();
        $sheet1->setName('Clasificacion');
        $writer->addRow(Row::fromValues(['Campeonato', $tournament->name, 'Código', $tournament->access_code]));
        $writer->addRow(Row::fromValues(['Modalidad', $tournament->format->label(), 'Estado', $tournament->status->label()]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Posición', 'Pareja', 'PJ', 'PG', 'PP', 'BYE', 'Chicas +', 'Chicas -', 'Pts +', 'Pts -', 'Dif Pts', '% Victorias']));

        /** @var TournamentStanding $st */
        foreach ($tournament->standings()->with('team')->orderBy('position')->get() as $st) {
            $writer->addRow(Row::fromValues([
                $st->position,
                $st->team?->name ?? '—',
                $st->played,
                $st->won,
                $st->lost,
                $st->byes,
                $st->chicas_won,
                $st->chicas_lost,
                $st->points_for,
                $st->points_against,
                $st->points_diff,
                round($st->win_percentage * 100, 1).'%',
            ]));
        }

        // Sheet 2: Enfrentamientos
        $sheet2 = $writer->addNewSheetAndMakeItCurrent();
        $sheet2->setName('Enfrentamientos');
        $writer->addRow(Row::fromValues(['#', 'Ronda', 'Mesa', 'Pareja A', 'Chicas A', 'Chicas B', 'Pareja B', 'Pts A', 'Pts B', 'Ganador', 'Estado']));

        /** @var TournamentMatch $m */
        foreach ($tournament->matches()->with(['round', 'table', 'teamA', 'teamB', 'winner'])->orderBy('match_number')->get() as $m) {
            $writer->addRow(Row::fromValues([
                $m->match_number,
                $m->round?->name ?? '—',
                $m->table?->name ?? '—',
                $m->teamA?->name ?? 'Por definir',
                $m->team_a_chicas,
                $m->team_b_chicas,
                $m->is_bye ? 'BYE' : ($m->teamB?->name ?? 'Por definir'),
                $m->team_a_total_points,
                $m->team_b_total_points,
                $m->winner?->name ?? '—',
                $m->status->label(),
            ]));
        }

        // Sheet 3: Parejas
        $sheet3 = $writer->addNewSheetAndMakeItCurrent();
        $sheet3->setName('Parejas');
        $writer->addRow(Row::fromValues(['Código', 'Nombre Pareja', 'Jugador 1', 'Jugador 2', 'Orden Sorteo']));
        foreach ($tournament->teams()->with('players')->orderBy('draw_seed_order')->get() as $team) {
            $writer->addRow(Row::fromValues([
                $team->code,
                $team->name,
                $team->players->get(0)?->name ?? '',
                $team->players->get(1)?->name ?? '',
                $team->draw_seed_order ?? '',
            ]));
        }

        $writer->close();

        return response()->download($filePath, "{$tournament->slug}-reporte.xlsx")->deleteFileAfterSend(true);
    }

    public function exportPdfSummary(Tournament $tournament)
    {
        $tournament->load([
            'activeRule',
            'teams.players',
            'rounds.matches.teamA',
            'rounds.matches.teamB',
            'rounds.matches.winner',
            'rounds.matches.table',
            'standings.team',
            'championTeam.players',
            'runnerUpTeam.players',
            'thirdPlaceTeam.players',
        ]);

        $pdf = Pdf::loadView('exports.tournament-summary-pdf', [
            'tournament' => $tournament,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$tournament->slug}-resumen.pdf");
    }

    public function exportCertificatePdf(Tournament $tournament, string $place = 'champion')
    {
        $tournament->load(['championTeam.players', 'runnerUpTeam.players', 'thirdPlaceTeam.players']);

        $team = match ($place) {
            'runner_up' => $tournament->runnerUpTeam,
            'third_place' => $tournament->thirdPlaceTeam,
            default => $tournament->championTeam,
        };

        $title = match ($place) {
            'runner_up' => 'SUBCAMPEÓN DEL CAMPEONATO',
            'third_place' => 'TERCER PUESTO',
            default => 'CAMPEÓN OFICIAL DEL CAMPEONATO',
        };

        $pdf = Pdf::loadView('exports.certificate-pdf', [
            'tournament' => $tournament,
            'team' => $team,
            'placeTitle' => $title,
            'place' => $place,
        ])->setPaper('a4', 'landscape');

        return $pdf->download("{$tournament->slug}-certificado-{$place}.pdf");
    }
}
