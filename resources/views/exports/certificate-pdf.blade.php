<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 24px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172E24; background: #F7F7F2; }
        .frame { border: 6px solid #123B2B; padding: 34px; text-align: center; background: #ffffff; }
        .inner { border: 2px solid #D4AF37; padding: 34px; }
        .brand { font-size: 16px; font-weight: bold; color: #16583D; letter-spacing: 3px; }
        .badge { display: inline-block; margin-top: 14px; padding: 6px 18px; background: #123B2B; color: #D4AF37; font-weight: bold; font-size: 13px; letter-spacing: 1px; }
        .team { font-size: 32px; font-weight: bold; color: #123B2B; margin: 22px 0 8px; }
        .players { font-size: 16px; color: #16583D; margin-bottom: 22px; }
        .meta { font-size: 13px; color: #172E24; margin-top: 18px; }
        .footer { margin-top: 34px; font-size: 11px; color: #555; }
    </style>
</head>
<body>
    <div class="frame">
        <div class="inner">
            <div class="brand">J40 · CUARENTA ECUATORIANO</div>
            <div class="badge">{{ $placeTitle }}</div>
            <p style="margin-top: 18px; font-size: 14px;">Se otorga el presente reconocimiento oficial a la pareja:</p>
            <div class="team">{{ $team?->name ?? 'Por definir' }}</div>
            <div class="players">{{ $team ? $team->players->pluck('name')->join(' y ') : '' }}</div>
            <div class="meta">
                Por su destacada participación en el campeonato<br>
                <strong style="font-size: 16px;">{{ $tournament->name }}</strong><br>
                {{ $tournament->venue ?: 'Ecuador' }} · {{ $tournament->completed_at ? ec_datetime($tournament->completed_at, 'd/m/Y') : now()->format('d/m/Y') }}
            </div>
            <div class="footer">
                Código de verificación: {{ $tournament->access_code }} · J40 Plataforma Oficial de Torneos
            </div>
        </div>
    </div>
</body>
</html>
