<?php

namespace Database\Seeders;

use App\Enums\TournamentFormat;
use App\Models\User;
use App\Services\Tournament\TournamentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTournamentSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoTournamentSeeder omitido en producción.');

            return;
        }

        $demoUser = User::query()->firstOrCreate(
            ['email' => 'demo@b40.ec'],
            [
                'name' => 'Organizador Demo B40',
                'password' => Hash::make('DemoB40#2026'),
                'email_verified_at' => now(),
                'accepted_terms_at' => now(),
            ],
        );

        /** @var TournamentService $service */
        $service = app(TournamentService::class);
        $res = $service->createTournament([
            'name' => 'Torneo Demostrativo Fiestas de Quito',
            'venue' => 'Salón Cultural Quito',
            'format' => TournamentFormat::SingleElimination,
            'tables_count' => 2,
            'decks_count' => 2,
        ], $demoUser);

        $tournament = $res['tournament'];
        $pairs = [
            ['ALY', 'Jorgito'],
            ['Elenita', 'Washito'],
            ['Katita', 'Huguito'],
            ['Joseph', 'Emi'],
            ['Mateo', 'Sofía'],
            ['Carlos', 'Paola'],
            ['Diego', 'Valeria'],
        ];

        foreach ($pairs as [$p1, $p2]) {
            $service->addTeam($tournament, $p1, $p2, null, null, $demoUser);
        }

        $service->startTournament($tournament, $demoUser, 'DEMO-QUITO-40');
    }
}
