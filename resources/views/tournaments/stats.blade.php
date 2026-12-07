@extends('layouts.app')

@section('title', "Estadísticas · {$tournament->name} · B40")

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <h1 class="text-2xl font-extrabold">Clasificación y Estadísticas: {{ $tournament->name }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('exports.csv', [$tournament, 'seccion' => 'standings']) }}" class="px-3.5 py-2 rounded-xl border text-xs font-bold">CSV Clasificación</a>
            <a href="{{ route('exports.xlsx', $tournament) }}" class="px-3.5 py-2 rounded-xl border text-xs font-bold">Excel (.xlsx)</a>
            <a href="{{ route('exports.pdf', $tournament) }}" class="px-3.5 py-2 rounded-xl bg-[#16583D] text-white text-xs font-bold">Reporte PDF</a>
        </div>
    </div>

    <x-tournament-nav :tournament="$tournament" :member="$member" active="stats" />

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Parejas</p>
            <p class="text-2xl font-extrabold tabular-nums">{{ $tournament->teams->count() }}</p>
        </div>
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Partidas completadas</p>
            <p class="text-2xl font-extrabold tabular-nums">{{ $tournament->matches->where('status', \App\Enums\MatchStatus::Completed)->count() }}</p>
        </div>
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Chicas jugadas</p>
            <p class="text-2xl font-extrabold tabular-nums">{{ $tournament->matches->flatMap->games->where('status', 'completed')->count() }}</p>
        </div>
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Zapateros</p>
            <p class="text-2xl font-extrabold tabular-nums text-[#D4AF37]">{{ $zapaterosCount }}</p>
        </div>
    </div>

    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 overflow-x-auto">
        <table class="w-full text-sm text-left tabular-nums">
            <thead>
                <tr class="border-b border-[#123B2B]/15 dark:border-white/15 text-xs">
                    <th class="py-2.5 px-2">Pos</th>
                    <th class="py-2.5 px-2">Pareja</th>
                    <th class="py-2.5 px-2">Grupo</th>
                    <th class="py-2.5 px-2 text-center">PJ</th>
                    <th class="py-2.5 px-2 text-center">PG</th>
                    <th class="py-2.5 px-2 text-center">PP</th>
                    <th class="py-2.5 px-2 text-center">BYE</th>
                    <th class="py-2.5 px-2 text-center">Ch+</th>
                    <th class="py-2.5 px-2 text-center">Ch-</th>
                    <th class="py-2.5 px-2 text-center">Pts+</th>
                    <th class="py-2.5 px-2 text-center">Pts-</th>
                    <th class="py-2.5 px-2 text-right">Dif</th>
                    <th class="py-2.5 px-2 text-right">% Vict</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#123B2B]/10 dark:divide-white/10">
                @foreach($tournament->standings as $st)
                    <tr>
                        <td class="py-2.5 px-2 font-extrabold">{{ $st->position }}</td>
                        <td class="py-2.5 px-2 font-bold">{{ $st->team?->name }}</td>
                        <td class="py-2.5 px-2 text-xs">{{ $st->group?->name ?? 'General' }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->played }}</td>
                        <td class="py-2.5 px-2 text-center font-bold text-[#16583D] dark:text-[#D4AF37]">{{ $st->won }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->lost }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->byes }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->chicas_won }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->chicas_lost }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->points_for }}</td>
                        <td class="py-2.5 px-2 text-center">{{ $st->points_against }}</td>
                        <td class="py-2.5 px-2 text-right">{{ $st->points_diff >= 0 ? '+'.$st->points_diff : $st->points_diff }}</td>
                        <td class="py-2.5 px-2 text-right">{{ number_format($st->win_percentage * 100, 1) }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
