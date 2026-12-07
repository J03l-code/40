@props(['tournament', 'member' => null, 'active' => 'overview'])

@php
    $canManage = $member && $member->hasPermission('manage_tournament');
    $tabs = [
        ['key' => 'overview', 'label' => 'Resumen', 'route' => route('tournaments.show', $tournament)],
        ['key' => 'brackets', 'label' => 'Llaves y Cuadro', 'route' => route('tournaments.brackets', $tournament)],
        ['key' => 'live', 'label' => 'En Vivo', 'route' => route('tournaments.live', $tournament)],
        ['key' => 'stats', 'label' => 'Clasificación y Stats', 'route' => route('tournaments.stats', $tournament)],
        ['key' => 'bigscreen', 'label' => 'Pantalla Gigante', 'route' => route('tournaments.big-screen', $tournament)],
    ];
    if ($canManage) {
        $tabs[] = ['key' => 'share', 'label' => 'Compartir y QR', 'route' => route('tournaments.share', $tournament)];
        $tabs[] = ['key' => 'audit', 'label' => 'Auditoría y Respaldos', 'route' => route('tournaments.audit', $tournament)];
    }
    if ($tournament->champion_team_id) {
        $tabs[] = ['key' => 'champion', 'label' => 'Campeón', 'route' => route('tournaments.champion', $tournament)];
    }
@endphp

<div class="mb-6 border-b border-[#123B2B]/15 dark:border-white/10 overflow-x-auto no-print">
    <nav class="flex gap-1 min-w-max pb-2" aria-label="Navegación del campeonato">
        @foreach ($tabs as $tab)
            <a href="{{ $tab['route'] }}"
               class="px-3.5 py-2 rounded-lg text-sm font-semibold whitespace-nowrap transition-colors {{ $active === $tab['key'] ? 'bg-[#16583D] text-[#F7F7F2] shadow-sm' : 'text-[#172E24]/80 dark:text-[#F7F7F2]/80 hover:bg-[#16583D]/10' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
