<?php

namespace App\Enums;

enum TournamentVisibility: string
{
    case Public = 'public';
    case Unlisted = 'unlisted';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Público',
            self::Unlisted => 'Solo con enlace o código',
            self::Private => 'Privado',
        };
    }
}
