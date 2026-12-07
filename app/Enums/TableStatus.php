<?php

namespace App\Enums;

enum TableStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case InPlay = 'in_play';
    case Paused = 'paused';
    case Finished = 'finished';
    case OutOfService = 'out_of_service';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::Reserved => 'Reservada',
            self::InPlay => 'En juego',
            self::Paused => 'Pausada',
            self::Finished => 'Finalizada',
            self::OutOfService => 'Fuera de servicio',
        };
    }
}
