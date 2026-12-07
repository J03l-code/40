<?php

namespace App\Enums;

enum MatchStatus: string
{
    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case AwaitingConfirmation = 'awaiting_confirmation';
    case Completed = 'completed';
    case Bye = 'bye';
    case Invalidated = 'invalidated';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Scheduled => 'Programado',
            self::InProgress => 'En juego',
            self::AwaitingConfirmation => 'Por confirmar',
            self::Completed => 'Finalizado',
            self::Bye => 'Pase directo (BYE)',
            self::Invalidated => 'Invalidado',
            self::Cancelled => 'Cancelado',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Bye, self::Cancelled], true);
    }
}
