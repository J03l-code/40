<?php

namespace App\Http\Controllers;

use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Tournament;
use Illuminate\Http\Response;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $publicTournaments = Tournament::query()
            ->where('visibility', TournamentVisibility::Public)
            ->whereIn('status', [TournamentStatus::Ready, TournamentStatus::InProgress, TournamentStatus::Completed])
            ->withCount('teams')
            ->latest('updated_at')
            ->take(6)
            ->get();

        return view('public.home', [
            'publicTournaments' => $publicTournaments,
        ]);
    }

    public function rulesGuide(): View
    {
        return view('public.rules-guide');
    }

    public function privacy(): View
    {
        return view('public.privacy');
    }

    public function terms(): View
    {
        return view('public.terms');
    }

    public function manifest(): Response
    {
        $brand = b40_setting('brand_name', config('b40.brand.name', 'B40'));
        $slogan = b40_setting('brand_slogan', config('b40.brand.slogan'));

        $manifest = [
            'name' => "{$brand} — Torneos del Cuarenta Ecuatoriano",
            'short_name' => $brand,
            'description' => $slogan,
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#123B2B',
            'theme_color' => '#16583D',
            'lang' => 'es-EC',
            'icons' => [
                [
                    'src' => '/icons/b40-icon-192.svg',
                    'sizes' => '192x192',
                    'type' => 'image/svg+xml',
                    'purpose' => 'any',
                ],
                [
                    'src' => '/icons/b40-icon-512.svg',
                    'sizes' => '512x512',
                    'type' => 'image/svg+xml',
                    'purpose' => 'any maskable',
                ],
            ],
        ];

        return response(json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 200, [
            'Content-Type' => 'application/manifest+json; charset=UTF-8',
        ]);
    }
}
