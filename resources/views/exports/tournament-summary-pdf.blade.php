<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #172E24; }
        .header { background: #123B2B; color: #F7F7F2; padding: 16px; border-bottom: 4px solid #D4AF37; margin-bottom: 16px; }
        .header h1 { margin: 0; font-size: 20px; }
        .header p { margin: 4px 0 0; color: #D4AF37; font-size: 11px; }
        h2 { color: #123B2B; border-bottom: 1px solid #16583D; padding-bottom: 4px; margin-top: 18px; font-size: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #d1d5db; padding: 5px 7px; text-align: left; }
        th { background: #16583D; color: #ffffff; font-size: 10px; }
        .champion-box { border: 2px solid #D4AF37; background: #F7F7F2; padding: 10px; margin-bottom: 12px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $tournament->name }}</h1>
        <p>J40 · {{ $tournament->format->label() }} · Código {{ $tournament->access_code }} · {{ $tournament->venue ?: 'Ecuador' }}</p>
    </div>

    @if($tournament->championTeam)
        <div class="champion-box">
            <strong>CAMPEÓN OFICIAL:</strong> {{ $tournament->championTeam->name }} ({{ $tournament->championTeam->players->pluck('name')->join(' y ') }})<br>
            @if($tournament->runnerUpTeam)
                <strong>Subcampeón:</strong> {{ $tournament->runnerUpTeam->name }}
            @endif
        </div>
    @endif

    <h2>Clasificación Oficial</h2>
    <table>
        <thead>
            <tr><th>Pos</th><th>Pareja</th><th>PJ</th><th>PG</th><th>PP</th><th>Ch+</th><th>Ch-</th><th>Pts+</th><th>Pts-</th><th>Dif</th></tr>
        </thead>
        <tbody>
            @foreach($tournament->standings as $st)
                <tr>
                    <td>{{ $st->position }}</td>
                    <td>{{ $st->team?->name }}</td>
                    <td>{{ $st->played }}</td>
                    <td>{{ $st->won }}</td>
                    <td>{{ $st->lost }}</td>
                    <td>{{ $st->chicas_won }}</td>
                    <td>{{ $st->chicas_lost }}</td>
                    <td>{{ $st->points_for }}</td>
                    <td>{{ $st->points_against }}</td>
                    <td>{{ $st->points_diff }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Enfrentamientos y Resultados</h2>
    <table>
        <thead>
            <tr><th>#</th><th>Fase</th><th>Pareja A</th><th>Chicas</th><th>Pareja B</th><th>Ganador</th><th>Estado</th></tr>
        </thead>
        <tbody>
            @foreach($tournament->rounds as $round)
                @foreach($round->matches as $m)
                    <tr>
                        <td>{{ $m->match_number }}</td>
                        <td>{{ $round->name }}</td>
                        <td>{{ $m->teamA?->name ?? 'Por definir' }}</td>
                        <td>{{ $m->is_bye ? 'BYE' : "{$m->team_a_chicas} - {$m->team_b_chicas}" }}</td>
                        <td>{{ $m->is_bye ? 'Pase directo' : ($m->teamB?->name ?? 'Por definir') }}</td>
                        <td>{{ $m->winner?->name ?? '—' }}</td>
                        <td>{{ $m->status->label() }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</body>
</html>
