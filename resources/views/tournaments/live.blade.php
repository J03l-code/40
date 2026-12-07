@extends('layouts.app')

@section('title', "En Vivo · {$tournament->name} · J40")

@section('content')
<div class="space-y-6"
     x-data="{
         version: {{ $tournament->version }},
         statusLabel: '{{ $tournament->status->label() }}',
         progressPct: {{ $tournament->progressPercentage() }},
         champion: @js($tournament->championTeam?->only(['id', 'name'])),
         matches: @js($tournament->matches->map(function($m){
             $ag = $m->games->where('status', 'in_progress')->sortBy('game_number')->first();
             return [
                 'id' => $m->id,
                 'match_number' => $m->match_number,
                 'round_name' => $m->round?->name,
                 'table_name' => $m->table?->name,
                 'status' => $m->status->value,
                 'status_label' => $m->status->label(),
                 'is_bye' => $m->is_bye,
                 'team_a_name' => $m->teamA?->name ?? 'Por definir',
                 'team_b_name' => $m->is_bye ? 'BYE' : ($m->teamB?->name ?? 'Por definir'),
                 'team_a_chicas' => $m->team_a_chicas,
                 'team_b_chicas' => $m->team_b_chicas,
                 'current_points_a' => $ag?->team_a_points ?? 0,
                 'current_points_b' => $ag?->team_b_points ?? 0,
                 'current_chica' => $ag?->game_number ?? 1,
                 'winner_name' => $m->winner?->name,
             ];
         })->values()),
         standings: @js($tournament->standings->map(fn($s) => [
             'position' => $s->position,
             'team_name' => $s->team?->name,
             'played' => $s->played,
             'won' => $s->won,
             'lost' => $s->lost,
             'chicas_won' => $s->chicas_won,
             'chicas_lost' => $s->chicas_lost,
             'points_diff' => $s->points_diff,
         ])->values()),
         syncStatus: 'synced',
         init() {
             window.b40CreatePoller({
                 url: '{{ route('api.v1.updates', $tournament) }}',
                 version: this.version,
                 intervalMs: {{ config('b40.polling.live_ms', 3500) }},
                 onStatus: (s) => this.syncStatus = s,
                 onUpdate: (data) => {
                     this.version = data.version;
                     this.statusLabel = data.status_label;
                     this.progressPct = data.progress_pct;
                     this.champion = data.champion;
                     this.matches = data.matches || [];
                     this.standings = data.standings || [];
                 }
             });
         }
     }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold">{{ $tournament->name }} · Marcador en Vivo</h1>
            <p class="text-xs opacity-75">Actualización automática sin recargar la página · <span x-text="statusLabel"></span> (<span x-text="progressPct"></span>%)</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-3 py-1 rounded-full text-xs font-bold"
                  :class="syncStatus === 'synced' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-red-500/15 text-red-700'"
                  x-text="syncStatus === 'synced' ? 'En línea · v' + version : 'Reconectando...'"></span>
            <a href="{{ route('tournaments.big-screen', $tournament) }}" class="px-4 py-2 rounded-xl bg-[#123B2B] text-[#D4AF37] text-xs font-bold">Pantalla Gigante</a>
        </div>
    </div>

    <x-tournament-nav :tournament="$tournament" :member="$member" active="live" />

    <template x-if="champion">
        <div class="rounded-2xl border-2 border-[#D4AF37] bg-[#D4AF37]/15 p-5 text-center">
            <p class="text-xs font-bold uppercase text-[#D4AF37]">Campeón del Torneo</p>
            <p class="text-2xl font-extrabold" x-text="champion.name"></p>
        </div>
    </template>

    <!-- Live Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <template x-for="m in matches.filter(x => !x.is_bye)" :key="m.id">
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/15 bg-white dark:bg-[#10241B] p-4 shadow-xs space-y-3"
                 :class="m.status === 'in_progress' ? 'b40-live-ring' : ''">
                <div class="flex items-center justify-between text-xs opacity-75">
                    <span class="font-mono font-bold">#<span x-text="m.match_number"></span> · <span x-text="m.round_name"></span></span>
                    <span class="inline-flex items-center gap-1.5 font-bold" :class="m.status === 'in_progress' ? 'text-red-600 dark:text-red-400' : 'text-[#16583D] dark:text-[#D4AF37]'">
                        <span x-show="m.status === 'in_progress'" class="h-2 w-2 rounded-full bg-red-500 animate-pulse"></span>
                        <span x-text="m.status === 'in_progress' ? ('EN VIVO · ' + (m.table_name || '')) : (m.table_name || m.status_label)"></span>
                    </span>
                </div>

                <div class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-sm truncate" x-text="m.team_a_name"></span>
                        <div class="flex items-center gap-2 font-mono">
                            <span class="text-xs opacity-70" x-show="m.status === 'in_progress'" x-text="m.current_points_a + ' pts'"></span>
                            <span class="px-2 py-0.5 rounded bg-[#123B2B] text-white font-bold text-sm tabular-nums" x-text="m.team_a_chicas"></span>
                        </div>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-sm truncate" x-text="m.team_b_name"></span>
                        <div class="flex items-center gap-2 font-mono">
                            <span class="text-xs opacity-70" x-show="m.status === 'in_progress'" x-text="m.current_points_b + ' pts'"></span>
                            <span class="px-2 py-0.5 rounded bg-[#123B2B] text-white font-bold text-sm tabular-nums" x-text="m.team_b_chicas"></span>
                        </div>
                    </div>
                </div>

                <div class="text-[11px] flex justify-between opacity-75 pt-1 border-t border-[#123B2B]/10 dark:border-white/10">
                    <span x-text="m.status === 'in_progress' ? ('Juego #' + m.current_chica) : m.status_label"></span>
                    <span x-show="m.winner_name" class="font-bold text-[#16583D] dark:text-[#D4AF37]" x-text="'Ganó: ' + m.winner_name"></span>
                </div>
            </div>
        </template>
    </div>

    <!-- Live Standings -->
    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/15 bg-white dark:bg-[#10241B] p-5">
        <h2 class="text-lg font-extrabold mb-3">Clasificación general</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="border-b border-[#123B2B]/15 dark:border-white/15 text-xs">
                        <th class="py-2">#</th>
                        <th class="py-2">Pareja</th>
                        <th class="py-2 text-center">PJ</th>
                        <th class="py-2 text-center">PG</th>
                        <th class="py-2 text-center">PP</th>
                        <th class="py-2 text-center">Juegos</th>
                        <th class="py-2 text-right">Dif Pts</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#123B2B]/10 dark:divide-white/10 tabular-nums">
                    <template x-for="st in standings" :key="st.position + '-' + st.team_name">
                        <tr>
                            <td class="py-2 font-bold" x-text="st.position"></td>
                            <td class="py-2 font-bold" x-text="st.team_name"></td>
                            <td class="py-2 text-center" x-text="st.played"></td>
                            <td class="py-2 text-center font-bold text-[#16583D] dark:text-[#D4AF37]" x-text="st.won"></td>
                            <td class="py-2 text-center" x-text="st.lost"></td>
                            <td class="py-2 text-center" x-text="st.chicas_won + '-' + st.chicas_lost"></td>
                            <td class="py-2 text-right" x-text="st.points_diff >= 0 ? '+' + st.points_diff : st.points_diff"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
