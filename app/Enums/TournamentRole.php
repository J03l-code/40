<?php

namespace App\Enums;

enum TournamentRole: string
{
    case Owner = 'owner';
    case CoOrganizer = 'co_organizer';
    case Judge = 'judge';
    case Participant = 'participant';
    case Spectator = 'spectator';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propietario',
            self::CoOrganizer => 'Coorganizador',
            self::Judge => 'Juez / Anotador',
            self::Participant => 'Participante',
            self::Spectator => 'Espectador',
        };
    }

    /**
     * @return list<string>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::Owner => [
                'manage_tournament',
                'manage_rules',
                'manage_teams',
                'manage_brackets',
                'manage_tables',
                'manage_members',
                'score_matches',
                'confirm_results',
                'correct_results',
                'report_incidents',
                'export_data',
                'archive_tournament',
                'delete_tournament',
            ],
            self::CoOrganizer => [
                'manage_teams',
                'manage_brackets',
                'manage_tables',
                'score_matches',
                'confirm_results',
                'correct_results',
                'report_incidents',
                'export_data',
            ],
            self::Judge => [
                'score_matches',
                'confirm_results',
                'report_incidents',
            ],
            self::Participant => [
                'view_own_matches',
                'report_incidents',
            ],
            self::Spectator => [],
        };
    }
}
