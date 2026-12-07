<?php

namespace App\Enums;

enum TournamentStatus: string
{
    case Draft = 'draft';
    case Ready = 'ready';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Ready => 'Listo para iniciar',
            self::InProgress => 'En curso',
            self::Paused => 'Pausado',
            self::Completed => 'Finalizado',
            self::Archived => 'Archivado',
        };
    }
}
