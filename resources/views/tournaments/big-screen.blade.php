@extends('layouts.big-screen')

@section('title', "Pantalla Gigante · {$tournament->name} · J40")

@section('content')
<div class="min-h-screen flex flex-col justify-between p-6 sm:p-10 space-y-6"
     x-data="{
         version: {{ $tournament->version }},
         slide: 0,
         autoRotate: true,
         champion: @js($tournament->championTeam?->only(['id', 'name'])),
         runnerUp: @js($tournament->runnerUpTeam?->only(['id', 'name'])),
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
         standings: @js($tournament->standings->take(10)->map(fn($s) => [
             'position' => $s->position,
             'team_name' => $s->team?->name,
             'played' => $s->played,
             'won' => $s->won,
             'chicas_won' => $s->chicas_won,
             'points_diff' => $s->points_diff,
         ])->values()),
         tables: @js($tournament->tables->map(fn($t) => ['name' => $t->name, 'status_label' => $t->status->label(), 'status' => $t->status->value])->values()),
         init() {
             setInterval(() => { if (this.autoRotate) this.slide = (this.slide + 1) % 3; }, 12000);
             window.b40CreatePoller({
                 url: '{{ route('api.v1.updates', $tournament) }}',
                 version: this.version,
                 intervalMs: {{ config('b40.polling.big_screen_ms', 4000) }},
                 onUpdate: (data) => {
                     this.version = data.version;
                     this.champion = data.champion;
                     this.runnerUp = data.runner_up;
                     this.matches = data.matches || [];
                     this.standings = (data.standings || []).slice(0, 10);
                     this.tables = data.tables || [];
                 }
             });
         },
         toggleFullscreen() {
             if (!document.fullscreenElement) document.documentElement.requestFullscreen?.();
             else document.exitFullscreen?.();
         }
     }">

    <!-- Header -->
    <header class="flex flex-wrap items-center justify-between gap-4 border-b border-[#D4AF37]/30 pb-4">
        <div class="flex items-center gap-4">
            <div class="h-14 w-14 rounded-2xl bg-[#16583D] border-2 border-[#D4AF37] flex items-center justify-center font-black text-2xl">J40</div>
            <div>
                <h1 class="text-3xl sm:text-5xl font-black tracking-tight text-[#F7F7F2]">{{ $tournament->name }}</h1>
                <p class="text-base text-[#D4AF37] font-bold">{{ $tournament->format->label() }} · Código {{ $tournament->access_code }}</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" @click="autoRotate = !autoRotate" class="px-4 py-2 rounded-xl bg-white/10 text-sm font-bold" x-text="autoRotate ? 'Rotación: Auto' : 'Rotación: Pausa'"></button>
            <button type="button" @click="slide = (slide + 1) % 3" class="px-4 py-2 rounded-xl bg-white/10 text-sm font-bold">Siguiente vista</button>
            <button type="button" @click="toggleFullscreen()" class="px-4 py-2 rounded-xl bg-[#D4AF37] text-[#123B2B] text-sm font-extrabold">Pantalla completa</button>
        </div>
    </header>

    <!-- Champion Banner -->
    <template x-if="champion">
        <div class="rounded-3xl bg-gradient-to-r from-[#123B2B] via-[#16583D] to-[#123B2B] border-2 border-[#D4AF37] p-8 text-center">
            <p class="text-lg font-extrabold uppercase tracking-widest text-[#D4AF37]">Campeón Oficial</p>
            <p class="text-5xl sm:text-6xl font-black text-white mt-2" x-text="champion.name"></p>
            <p class="text-xl text-white/80 mt-2" x-show="runnerUp" x-text="'Subcampeón: ' + runnerUp?.name"></p>
        </div>
    </template>

    <!-- Slide 0: Live Matches on Tables -->
    <section x-show="slide === 0" class="flex-1 space-y-6">
        <h2 class="text-2xl font-extrabold text-[#D4AF37]">Partidas en curso</h2>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <template x-for="m in matches.filter(x => x.status === 'in_progress' || x.status === 'awaiting_confirmation')" :key="m.id">
                <div class="b40-live-ring rounded-3xl bg-[#123B2B] p-6 space-y-4">
                    <div class="flex justify-between items-center text-lg font-bold text-[#D4AF37]">
                        <span class="inline-flex items-center gap-2">
                            <span class="h-3 w-3 rounded-full bg-red-500 animate-pulse"></span>
                            <span x-text="'EN VIVO · ' + (m.table_name || ('Partida #' + m.match_number))"></span>
                        </span>
                        <span x-text="'Juego #' + m.current_chica"></span>
                    </div>
                    <div class="grid grid-cols-11 items-center gap-2 text-center">
                        <div class="col-span-4 text-left">
                            <p class="text-2xl font-black truncate" x-text="m.team_a_name"></p>
                            <p class="text-sm text-[#D4AF37] font-bold" x-text="m.team_a_chicas + ' juegos'"></p>
                        </div>
                        <div class="col-span-3 flex items-center justify-center gap-3">
                            <span class="text-5xl font-black tabular-nums" x-text="m.current_points_a"></span>
                            <span class="text-2xl opacity-50">-</span>
                            <span class="text-5xl font-black tabular-nums" x-text="m.current_points_b"></span>
                        </div>
                        <div class="col-span-4 text-right">
                            <p class="text-2xl font-black truncate" x-text="m.team_b_name"></p>
                            <p class="text-sm text-[#D4AF37] font-bold" x-text="m.team_b_chicas + ' juegos'"></p>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </section>

    <!-- Slide 1: Upcoming & Recent Results -->
    <section x-show="slide === 1" class="flex-1 grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="space-y-4">
            <h2 class="text-2xl font-extrabold text-[#D4AF37]">Próximos enfrentamientos</h2>
            <template x-for="m in matches.filter(x => !x.is_bye && (x.status === 'scheduled' || x.status === 'pending')).slice(0, 6)" :key="m.id">
                <div class="rounded-2xl bg-[#123B2B] p-4 flex justify-between items-center text-lg font-bold">
                    <span x-text="m.team_a_name + ' vs ' + m.team_b_name"></span>
                    <span class="text-[#D4AF37] text-sm" x-text="m.table_name || m.round_name"></span>
                </div>
            </template>
        </div>
        <div class="space-y-4">
            <h2 class="text-2xl font-extrabold text-emerald-300">Resultados recientes</h2>
            <template x-for="m in matches.filter(x => !x.is_bye && x.status === 'completed').slice(-6).reverse()" :key="m.id">
                <div class="rounded-2xl bg-[#123B2B] p-4 flex justify-between items-center text-lg">
                    <span class="font-bold" x-text="m.team_a_name + ' (' + m.team_a_chicas + ') - (' + m.team_b_chicas + ') ' + m.team_b_name"></span>
                    <span class="text-[#D4AF37] text-sm font-extrabold" x-text="'Ganó: ' + m.winner_name"></span>
                </div>
            </template>
        </div>
    </section>

    <!-- Slide 2: Standings & Tables Status -->
    <section x-show="slide === 2" class="flex-1 grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 rounded-3xl bg-[#123B2B] p-6">
            <h2 class="text-2xl font-extrabold text-[#D4AF37] mb-4">Clasificación</h2>
            <table class="w-full text-lg text-left tabular-nums">
                <thead>
                    <tr class="border-b border-white/20 text-sm text-[#D4AF37]">
                        <th class="py-2">#</th><th class="py-2">Pareja</th><th class="py-2 text-center">PJ</th><th class="py-2 text-center">PG</th><th class="py-2 text-right">Dif</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/10">
                    <template x-for="st in standings" :key="st.position + '-' + st.team_name">
                        <tr>
                            <td class="py-2.5 font-black" x-text="st.position"></td>
                            <td class="py-2.5 font-bold" x-text="st.team_name"></td>
                            <td class="py-2.5 text-center" x-text="st.played"></td>
                            <td class="py-2.5 text-center font-black text-[#D4AF37]" x-text="st.won"></td>
                            <td class="py-2.5 text-right" x-text="st.points_diff >= 0 ? '+' + st.points_diff : st.points_diff"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div class="rounded-3xl bg-[#123B2B] p-6 space-y-4">
            <h2 class="text-2xl font-extrabold text-[#D4AF37]">Mesas (barajas)</h2>
            <div class="space-y-2.5">
                <template x-for="t in tables" :key="t.name">
                    <div class="rounded-xl bg-black/25 px-4 py-3 flex justify-between items-center text-lg font-bold">
                        <span x-text="t.name"></span>
                        <span class="text-sm text-[#D4AF37]" x-text="t.status_label"></span>
                    </div>
                </template>
            </div>
        </div>
    </section>

    <!-- Footer with QR -->
    <footer class="flex items-center justify-between border-t border-white/15 pt-4">
        <p class="text-sm opacity-75">Sigue las llaves y resultados desde tu celular escaneando el código QR</p>
        <div class="bg-white p-1.5 rounded-xl">{!! $qrSvg !!}</div>
    </footer>
</div>
@endsection
