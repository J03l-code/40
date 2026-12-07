@extends('layouts.app')

@section('title', "{$tournament->name} · J40")

@section('content')
@php
    $canManage = $member && $member->hasPermission('manage_tournament');
    $canTables = $member && $member->hasPermission('manage_tables');
    $canScore = $member && $member->hasPermission('score_matches');
    $pct = $tournament->progressPercentage();
@endphp

<div class="space-y-6"
     x-data="{
         winModal: {
             open: false,
             actionUrl: '',
             teamAId: null,
             teamBId: null,
             teamAName: '',
             teamBName: '',
             winnerId: null,
             winnerName: '',
             loserName: '',
             pointsA: 40,
             pointsB: 0,
             chicasA: 2,
             chicasB: 0,
             chicasToWin: 2,
             bestOf: 3
         },
         openWinnerModal(cfg) {
             const isA = cfg.winnerId === cfg.teamAId;
             this.winModal = {
                 open: true,
                 actionUrl: cfg.actionUrl,
                 teamAId: cfg.teamAId,
                 teamBId: cfg.teamBId,
                 teamAName: cfg.teamAName,
                 teamBName: cfg.teamBName,
                 winnerId: cfg.winnerId,
                 winnerName: isA ? cfg.teamAName : cfg.teamBName,
                 loserName: isA ? cfg.teamBName : cfg.teamAName,
                 pointsA: isA ? 40 : 20,
                 pointsB: isA ? 20 : 40,
                 chicasA: isA ? cfg.chicasToWin : 0,
                 chicasB: isA ? 0 : cfg.chicasToWin,
                 chicasToWin: cfg.chicasToWin,
                 bestOf: cfg.bestOf
             };
         },
         setPresetGames(wGames, lGames) {
             if (this.winModal.winnerId === this.winModal.teamAId) {
                 this.winModal.chicasA = wGames;
                 this.winModal.chicasB = lGames;
             } else {
                 this.winModal.chicasB = wGames;
                 this.winModal.chicasA = lGames;
             }
         }
     }">
    <!-- Tournament Header Card -->
    <div class="felt-surface rounded-3xl p-6 sm:p-8 text-[#F7F7F2] shadow-md flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs font-bold px-2.5 py-1 rounded-lg bg-[#D4AF37] text-[#123B2B]">{{ $tournament->access_code }}</span>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-white/15">{{ $tournament->status->label() }}</span>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-white/15">{{ $tournament->format->label() }}</span>
                @if($member)
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-emerald-400/20 text-emerald-200">Tu rol: {{ $member->role->label() }}</span>
                @endif
            </div>
            <h1 class="text-2xl sm:text-4xl font-extrabold">{{ $tournament->name }}</h1>
            <p class="text-sm text-[#F7F7F2]/80">
                {{ $tournament->venue ?: 'Sede presencial' }} · {{ $tournament->teams->count() }} parejas · Límite simultáneo: {{ $simultaneousLimit }} mesas/barajas · Semilla: <code class="font-mono">{{ $tournament->draw_seed ?? 'pendiente' }}</code>
            </p>
            <div class="max-w-md pt-2">
                <div class="flex justify-between text-xs mb-1"><span>Progreso del torneo</span><span class="font-bold tabular-nums">{{ $pct }}%</span></div>
                <div class="h-2 rounded-full bg-black/30 overflow-hidden">
                    <div class="h-full bg-[#D4AF37]" style="width: {{ $pct }}%"></div>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-4">
            <div class="hidden sm:block bg-white p-2 rounded-xl shadow">
                {!! $qrSvg !!}
            </div>
            <div class="flex flex-col gap-2">
                @if($canManage && $tournament->status === \App\Enums\TournamentStatus::Draft)
                    <a href="{{ route('tournaments.wizard.step', [$tournament, 6]) }}" class="px-4 py-2.5 rounded-xl bg-[#D4AF37] text-[#123B2B] font-extrabold text-sm text-center">Completar configuración</a>
                @endif
                <a href="{{ route('tournaments.big-screen', $tournament) }}" class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 text-white font-bold text-sm text-center">Modo Pantalla Gigante</a>
                <div class="flex gap-2">
                    <a href="{{ route('exports.pdf', $tournament) }}" class="px-3 py-1.5 rounded-lg bg-black/30 text-xs font-bold">PDF</a>
                    <a href="{{ route('exports.xlsx', $tournament) }}" class="px-3 py-1.5 rounded-lg bg-black/30 text-xs font-bold">Excel</a>
                    <a href="{{ route('exports.csv', $tournament) }}" class="px-3 py-1.5 rounded-lg bg-black/30 text-xs font-bold">CSV</a>
                </div>
            </div>
        </div>
    </div>

    <x-tournament-nav :tournament="$tournament" :member="$member" active="overview" />

    <!-- Champion Banner if finished -->
    @if($tournament->championTeam)
        <div class="rounded-3xl border-2 border-[#D4AF37] bg-[#D4AF37]/15 p-6 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-wider text-[#D4AF37]">Campeón Oficial</p>
                <h2 class="text-2xl font-extrabold">{{ $tournament->championTeam->name }}</h2>
                @if($tournament->runnerUpTeam)
                    <p class="text-sm opacity-80">Subcampeón: {{ $tournament->runnerUpTeam->name }}</p>
                @endif
            </div>
            <div class="flex gap-2">
                <a href="{{ route('tournaments.champion', $tournament) }}" class="px-4 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">Ver ceremonia y resumen</a>
                <a href="{{ route('exports.certificate', [$tournament, 'champion']) }}" class="px-4 py-2.5 rounded-xl border border-[#D4AF37] font-bold text-sm">Certificado PDF</a>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Active & Ready Matches + Tables -->
        <div class="lg:col-span-7 space-y-6">
            @php
                $playingNow = $tournament->matches->whereIn('status', [
                    \App\Enums\MatchStatus::InProgress,
                    \App\Enums\MatchStatus::AwaitingConfirmation,
                ]);
                $upcomingQueue = $eligibleNext->filter(fn ($m) => ! $playingNow->contains('id', $m->id))->values();
            @endphp

            <!-- PLAYING NOW (LIVE WITH BLINKING RED BORDER) -->
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full bg-red-500 animate-ping"></span>
                        <h2 class="text-lg font-extrabold">Jugando ahora (En vivo)</h2>
                    </div>
                    @if($canTables && $playingNow->count() < $simultaneousLimit && $upcomingQueue->isNotEmpty())
                        <form method="POST" action="{{ route('tables.auto-assign', $tournament) }}">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#16583D] text-white text-xs font-bold shadow-xs">
                                Pasar siguientes a mesa libre
                            </button>
                        </form>
                    @endif
                </div>

                @forelse($playingNow as $m)
                    <div class="b40-live-ring rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-red-500/15 text-red-600 dark:text-red-400 font-extrabold">
                                    <span class="h-2 w-2 rounded-full bg-red-500 animate-pulse"></span>
                                    EN VIVO
                                </span>
                                <span class="font-bold text-[#123B2B] dark:text-[#D4AF37]">{{ $m->table?->name ?? 'Mesa asignada' }}</span>
                                <span class="opacity-70">Partida #{{ $m->match_number }} · {{ $m->round?->name }}</span>
                            </div>
                            @if($canScore)
                                <a href="{{ route('scorer.show', [$tournament, $m]) }}" class="text-xs font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">
                                    Poner puntos exactos &rarr;
                                </a>
                            @endif
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <p class="font-extrabold text-lg">
                                {{ $m->teamA?->name }} <span class="text-xs font-semibold opacity-60 mx-1">vs</span> {{ $m->teamB?->name }}
                            </p>

                            @if($canScore && $m->team_a_id && $m->team_b_id)
                                <div class="flex flex-wrap gap-2">
                                    <button type="button"
                                            @click="openWinnerModal({
                                                actionUrl: '{{ route('scorer.quick-winner', [$tournament, $m]) }}',
                                                teamAId: {{ $m->team_a_id }},
                                                teamBId: {{ $m->team_b_id }},
                                                teamAName: @js($m->teamA?->name),
                                                teamBName: @js($m->teamB?->name),
                                                winnerId: {{ $m->team_a_id }},
                                                chicasToWin: {{ $m->chicas_to_win }},
                                                bestOf: {{ $m->best_of }}
                                            })"
                                            class="px-4 py-2 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white text-xs font-extrabold shadow-xs">
                                        Ganó {{ $m->teamA?->name }}
                                    </button>
                                    <button type="button"
                                            @click="openWinnerModal({
                                                actionUrl: '{{ route('scorer.quick-winner', [$tournament, $m]) }}',
                                                teamAId: {{ $m->team_a_id }},
                                                teamBId: {{ $m->team_b_id }},
                                                teamAName: @js($m->teamA?->name),
                                                teamBName: @js($m->teamB?->name),
                                                winnerId: {{ $m->team_b_id }},
                                                chicasToWin: {{ $m->chicas_to_win }},
                                                bestOf: {{ $m->best_of }}
                                            })"
                                            class="px-4 py-2 rounded-xl bg-[#123B2B] hover:bg-black text-[#D4AF37] border border-[#D4AF37]/40 text-xs font-extrabold shadow-xs">
                                        Ganó {{ $m->teamB?->name }}
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-[#123B2B]/20 p-4 text-center space-y-2">
                        <p class="text-sm opacity-75">No hay partidas en mesa ahora mismo.</p>
                        @if($canTables && $upcomingQueue->isNotEmpty())
                            <form method="POST" action="{{ route('tables.auto-assign', $tournament) }}">
                                @csrf
                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#16583D] text-white text-xs font-bold">
                                    Empezar siguientes partidas en mesas libres
                                </button>
                            </form>
                        @endif
                    </div>
                @endforelse
            </div>

            <!-- WHO PLAYS NEXT (CLEAR QUEUE) -->
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold">Quién juega siguiente (En espera)</h2>
                    <a href="{{ route('tournaments.live', $tournament) }}" class="text-xs font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">Ver en vivo</a>
                </div>

                @forelse($upcomingQueue->take(6) as $idx => $m)
                    <div class="rounded-xl border border-[#123B2B]/15 dark:border-white/10 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 {{ $idx === 0 ? 'bg-[#D4AF37]/10 border-[#D4AF37]/50' : '' }}">
                        <div>
                            <div class="flex items-center gap-2 text-xs">
                                @if($idx === 0)
                                    <span class="px-2 py-0.5 rounded bg-[#D4AF37] text-[#123B2B] font-extrabold">SIGUIENTE</span>
                                @endif
                                <span class="font-mono font-bold">#{{ $m->match_number }}</span>
                                <span class="opacity-70">{{ $m->round?->name }}</span>
                            </div>
                            <p class="font-bold text-sm mt-0.5">{{ $m->teamA?->name }} vs {{ $m->teamB?->name }}</p>
                        </div>

                        @if($canScore && $m->team_a_id && $m->team_b_id)
                            <div class="flex items-center gap-2">
                                @if($canTables && $tournament->tables->where('status', \App\Enums\TableStatus::Available)->isNotEmpty())
                                    <form method="POST" action="{{ route('tables.assign', $tournament) }}">
                                        @csrf
                                        <input type="hidden" name="match_id" value="{{ $m->id }}">
                                        <input type="hidden" name="table_id" value="{{ $tournament->tables->where('status', \App\Enums\TableStatus::Available)->first()->id }}">
                                        <input type="hidden" name="mark_in_play" value="1">
                                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-[#16583D] text-white text-xs font-bold">
                                            Pasar a {{ $tournament->tables->where('status', \App\Enums\TableStatus::Available)->first()->name }}
                                        </button>
                                    </form>
                                @endif
                                <a href="{{ route('scorer.show', [$tournament, $m]) }}" class="px-3 py-2 rounded-xl border text-xs font-semibold">Anotar</a>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-sm opacity-70 py-3 text-center">No hay más partidas pendientes en espera.</p>
                @endforelse
            </div>

            <!-- Tables Management -->
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold">Mesas (barajas): {{ $tournament->tables->count() }} / {{ $tournament->decks_count }}</h2>
                    @if($canTables)
                        <form method="POST" action="{{ route('tables.store', $tournament) }}" class="flex gap-2">
                            @csrf
                            <input type="text" name="name" required placeholder="Nueva mesa" class="w-28 rounded-lg border px-2.5 py-1 text-xs bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <button type="submit" class="px-3 py-1 rounded-lg bg-[#16583D] text-white text-xs font-bold">+ Mesa</button>
                        </form>
                    @endif
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach($tournament->tables as $tbl)
                        <div class="rounded-xl border border-[#123B2B]/15 dark:border-white/10 p-3 space-y-2">
                            <div class="flex justify-between items-center">
                                <span class="font-bold text-sm">{{ $tbl->name }}</span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-[#16583D]/10">{{ $tbl->status->label() }}</span>
                            </div>
                            @if($canTables && $tbl->status !== \App\Enums\TableStatus::InPlay)
                                <form method="POST" action="{{ route('tables.status', [$tournament, $tbl]) }}" class="flex gap-1">
                                    @csrf
                                    @method('PATCH')
                                    <select name="status" class="flex-1 rounded border px-1.5 py-1 text-[11px] bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                        <option value="available" @selected($tbl->status === \App\Enums\TableStatus::Available)>Disponible</option>
                                        <option value="paused" @selected($tbl->status === \App\Enums\TableStatus::Paused)>Pausada</option>
                                        <option value="out_of_service" @selected($tbl->status === \App\Enums\TableStatus::OutOfService)>Fuera de servicio</option>
                                    </select>
                                    <button type="submit" class="px-2 py-1 rounded bg-[#123B2B] text-white text-[11px]">OK</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Standings & Management Actions -->
        <div class="lg:col-span-5 space-y-6">
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-3">
                <h2 class="text-lg font-extrabold">Tabla de posiciones</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead>
                            <tr class="border-b border-[#123B2B]/15 dark:border-white/15">
                                <th class="py-2">#</th>
                                <th class="py-2">Pareja</th>
                                <th class="py-2 text-center">PJ</th>
                                <th class="py-2 text-center">PG</th>
                                <th class="py-2 text-center">JG</th>
                                <th class="py-2 text-right">Dif</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#123B2B]/10 dark:divide-white/10 tabular-nums">
                            @foreach($tournament->standings->take(12) as $st)
                                <tr>
                                    <td class="py-2 font-bold">{{ $st->position }}</td>
                                    <td class="py-2 font-semibold">{{ $st->team?->name }}</td>
                                    <td class="py-2 text-center">{{ $st->played }}</td>
                                    <td class="py-2 text-center font-bold">{{ $st->won }}</td>
                                    <td class="py-2 text-center">{{ $st->chicas_won }}</td>
                                    <td class="py-2 text-right">{{ $st->points_diff >= 0 ? '+'.$st->points_diff : $st->points_diff }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Report Incident & Lifecycle Controls -->
            @if($member)
                <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-4">
                    <h3 class="font-bold text-sm">Registrar incidencia en el torneo</h3>
                    <form method="POST" action="{{ route('incidents.store', $tournament) }}" class="space-y-2.5 text-xs">
                        @csrf
                        <input name="title" type="text" required placeholder="Título breve de la incidencia" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                        <div class="grid grid-cols-2 gap-2">
                            <select name="category" class="rounded-lg border px-2 py-1.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                <option value="score_dispute">Disputa de marcador</option>
                                <option value="rule_question">Duda reglamentaria</option>
                                <option value="technical">Problema técnico</option>
                                <option value="other">Otro</option>
                            </select>
                            <select name="severity" class="rounded-lg border px-2 py-1.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                <option value="low">Baja</option>
                                <option value="medium" selected>Media</option>
                                <option value="high">Alta</option>
                            </select>
                        </div>
                        <textarea name="description" rows="2" required placeholder="Describe lo ocurrido..." class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]"></textarea>
                        <button type="submit" class="px-4 py-2 rounded-lg bg-[#123B2B] text-white font-bold">Enviar incidencia</button>
                    </form>

                    @if($canManage)
                        <div class="pt-4 border-t border-[#123B2B]/10 dark:border-white/10 flex flex-wrap gap-2">
                            @auth
                                <form method="POST" action="{{ route('tournaments.duplicate', $tournament) }}">
                                    @csrf
                                    <button type="submit" class="px-3 py-1.5 rounded-lg border text-xs font-bold">Duplicar configuración</button>
                                </form>
                            @endauth
                            <form method="POST" action="{{ route('tournaments.archive', $tournament) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg border text-xs font-bold">Archivar</button>
                            </form>
                            @if($member->hasPermission('delete_tournament'))
                                <form method="POST" action="{{ route('tournaments.destroy', $tournament) }}" onsubmit="return confirm('¿Eliminar este torneo permanentemente?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#B91C1C] text-white text-xs font-bold">Eliminar</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- VISUAL SCORE MODAL ("¿Cuánto a cuánto quedaron?") -->
    <div x-show="winModal.open" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4"
         @keydown.escape.window="winModal.open = false">
        <div class="w-full max-w-md rounded-3xl border border-[#D4AF37]/40 bg-white dark:bg-[#10241B] p-6 shadow-2xl space-y-5"
             @click.outside="winModal.open = false">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#16583D]/15 text-[#16583D] dark:text-[#D4AF37] text-[11px] font-extrabold uppercase">Registrar marcador final</span>
                    <h3 class="text-xl font-extrabold mt-1">Ganó: <span class="text-[#16583D] dark:text-[#D4AF37]" x-text="winModal.winnerName"></span></h3>
                    <p class="text-xs opacity-75">Indica cuánto a cuánto quedaron para que quede guardado en las estadísticas.</p>
                </div>
                <button type="button" @click="winModal.open = false" class="p-1.5 rounded-lg hover:bg-black/10 text-sm font-bold">&times;</button>
            </div>

            <form method="POST" :action="winModal.actionUrl" class="space-y-4">
                @csrf
                <input type="hidden" name="winner_team_id" :value="winModal.winnerId">

                <!-- Quick Games Preset -->
                <div class="space-y-1.5" x-show="winModal.bestOf > 1">
                    <p class="text-xs font-bold">Marcador en juegos (Mejor de <span x-text="winModal.bestOf"></span>)</p>
                    <div class="flex flex-wrap gap-2">
                        <template x-if="winModal.bestOf === 3">
                            <div class="flex gap-2 w-full">
                                <button type="button" @click="setPresetGames(2, 0)" class="flex-1 py-2 rounded-xl border text-xs font-extrabold hover:bg-[#16583D]/10" :class="(winModal.winnerId === winModal.teamAId ? winModal.chicasA === 2 && winModal.chicasB === 0 : winModal.chicasB === 2 && winModal.chicasA === 0) ? 'bg-[#16583D] text-white border-[#16583D]' : ''">2 - 0</button>
                                <button type="button" @click="setPresetGames(2, 1)" class="flex-1 py-2 rounded-xl border text-xs font-extrabold hover:bg-[#16583D]/10" :class="(winModal.winnerId === winModal.teamAId ? winModal.chicasA === 2 && winModal.chicasB === 1 : winModal.chicasB === 2 && winModal.chicasA === 1) ? 'bg-[#16583D] text-white border-[#16583D]' : ''">2 - 1</button>
                            </div>
                        </template>
                        <template x-if="winModal.bestOf === 5">
                            <div class="flex gap-2 w-full">
                                <button type="button" @click="setPresetGames(3, 0)" class="flex-1 py-2 rounded-xl border text-xs font-extrabold">3 - 0</button>
                                <button type="button" @click="setPresetGames(3, 1)" class="flex-1 py-2 rounded-xl border text-xs font-extrabold">3 - 1</button>
                                <button type="button" @click="setPresetGames(3, 2)" class="flex-1 py-2 rounded-xl border text-xs font-extrabold">3 - 2</button>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Points Inputs -->
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-2xl p-3 border" :class="winModal.winnerId === winModal.teamAId ? 'border-[#16583D] bg-[#16583D]/10' : 'bg-[#F7F7F2] dark:bg-[#0B1B14]'">
                        <p class="text-xs font-bold truncate mb-1" x-text="winModal.teamAName"></p>
                        <label class="block text-[11px] opacity-75">Puntos</label>
                        <input type="number" name="team_a_points" x-model.number="winModal.pointsA" min="0" max="200" required
                               class="w-full mt-0.5 rounded-xl border px-2 py-2 text-xl font-black text-center tabular-nums bg-white dark:bg-[#10241B]">
                        <input type="hidden" name="team_a_chicas" :value="winModal.chicasA">
                    </div>
                    <div class="rounded-2xl p-3 border" :class="winModal.winnerId === winModal.teamBId ? 'border-[#16583D] bg-[#16583D]/10' : 'bg-[#F7F7F2] dark:bg-[#0B1B14]'">
                        <p class="text-xs font-bold truncate mb-1" x-text="winModal.teamBName"></p>
                        <label class="block text-[11px] opacity-75">Puntos</label>
                        <input type="number" name="team_b_points" x-model.number="winModal.pointsB" min="0" max="200" required
                               class="w-full mt-0.5 rounded-xl border px-2 py-2 text-xl font-black text-center tabular-nums bg-white dark:bg-[#10241B]">
                        <input type="hidden" name="team_b_chicas" :value="winModal.chicasB">
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <button type="button" @click="winModal.open = false" class="px-4 py-3 rounded-xl border text-sm font-bold">Cancelar</button>
                    <button type="submit" class="flex-1 py-3 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-extrabold text-sm shadow-sm">
                        Guardar y pasar al siguiente
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
