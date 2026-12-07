<?php

namespace App\Enums;

enum TournamentFormat: string
{
    case SingleElimination = 'single_elimination';
    case RoundRobin = 'round_robin';
    case Swiss = 'swiss';
    case GroupStage = 'group_stage';
    case DoubleElimination = 'double_elimination';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::SingleElimination => 'Eliminación directa',
            self::RoundRobin => 'Todos contra todos',
            self::Swiss => 'Sistema suizo',
            self::GroupStage => 'Fase de grupos y llaves',
            self::DoubleElimination => 'Doble eliminación',
            self::Custom => 'Formato personalizado',
        };
    }
}
