<?php

namespace App\Enums;

enum ScoreEventType: string
{
    case PointsQuick = 'points_quick';
    case Caida = 'caida';
    case Limpia = 'limpia';
    case CaidaYLimpia = 'caida_y_limpia';
    case Ronda = 'ronda';
    case Ronda4 = 'ronda_4';
    case Carton = 'carton';
    case Penalty = 'penalty';
    case CustomPoints = 'custom_points';
    case ManualCorrection = 'manual_correction';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::PointsQuick => 'Puntos rápidos',
            self::Caida => 'Caída',
            self::Limpia => 'Limpia',
            self::CaidaYLimpia => 'Caída y limpia',
            self::Ronda => 'Ronda (3 iguales)',
            self::Ronda4 => 'Ronda doble (4 iguales)',
            self::Carton => 'Cartón / Conteo',
            self::Penalty => 'Penalización',
            self::CustomPoints => 'Puntuación personalizada',
            self::ManualCorrection => 'Corrección manual',
            self::Reversal => 'Reversión',
        };
    }
}
