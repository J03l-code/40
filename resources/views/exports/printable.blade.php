@extends('layouts.app')

@section('title', "Imprimir · {$tournament->name} · B40")

@section('content')
<div class="space-y-6">
    <div class="flex justify-between items-center no-print">
        <a href="{{ route('tournaments.show', $tournament) }}" class="text-sm font-bold text-[#16583D]">&larr; Volver al torneo</a>
        <button type="button" onclick="window.print()" class="px-5 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">Imprimir ahora</button>
    </div>

    <div class="bg-white text-black p-6 rounded-2xl border space-y-6">
        <div class="border-b pb-4">
            <h1 class="text-2xl font-extrabold">{{ $tournament->name }}</h1>
            <p class="text-xs">Código {{ $tournament->access_code }} · {{ $tournament->format->label() }} · {{ $tournament->venue ?: 'Ecuador' }}</p>
        </div>

        <h2 class="font-bold text-lg">Cuadro de Enfrentamientos</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($tournament->rounds as $round)
                <div class="border rounded-xl p-3 space-y-2">
                    <h3 class="font-bold text-sm border-b pb-1">{{ $round->name }}</h3>
                    @foreach($round->matches as $m)
                        <div class="text-xs flex justify-between py-1 border-b border-dashed">
                            <span>#{{ $m->match_number }} {{ $m->teamA?->name ?? 'Por definir' }} vs {{ $m->is_bye ? 'BYE' : ($m->teamB?->name ?? 'Por definir') }}</span>
                            <span class="font-mono font-bold">{{ $m->is_bye ? 'BYE' : "{$m->team_a_chicas}-{$m->team_b_chicas}" }}</span>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
