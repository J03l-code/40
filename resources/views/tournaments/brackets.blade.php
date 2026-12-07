@extends('layouts.app')

@section('title', "Llaves · {$tournament->name} · J40")

@section('content')
@php
    $canBrackets = $member && $member->hasPermission('manage_brackets');
    $canScore = $member && $member->hasPermission('score_matches');
@endphp

<div class="space-y-6" x-data="{ zoom: 1, compact: false, activeStage: 0 }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 no-print">
        <div>
            <h1 class="text-2xl font-extrabold">Llaves y Cuadro: {{ $tournament->name }}</h1>
            <p class="text-xs opacity-75">Semilla de sorteo: <code class="font-mono">{{ $tournament->draw_seed ?? 'N/A' }}</code></p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="zoom = Math.max(0.65, +(zoom - 0.1).toFixed(2))" class="px-3 py-1.5 rounded-lg border text-xs font-bold">-</button>
            <span class="text-xs font-mono" x-text="Math.round(zoom * 100) + '%'"></span>
            <button type="button" @click="zoom = Math.min(1.4, +(zoom + 0.1).toFixed(2))" class="px-3 py-1.5 rounded-lg border text-xs font-bold">+</button>
            <button type="button" @click="compact = !compact" class="px-3 py-1.5 rounded-lg border text-xs font-bold" x-text="compact ? 'Vista completa' : 'Vista compacta'"></button>
            <a href="{{ route('exports.printable', $tournament) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-[#123B2B] text-white text-xs font-bold">Imprimir</a>
        </div>
    </div>

    <x-tournament-nav :tournament="$tournament" :member="$member" active="brackets" />

    <!-- Graphical Tournament Pipeline & Legend -->
    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4 sm:p-5 space-y-4 no-print">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-extrabold text-[#123B2B] dark:text-[#D4AF37]">¿Cómo funciona este campeonato? ({{ $tournament->format->label() }})</h2>
                <p class="text-xs opacity-80 mt-0.5">
                    @switch($tournament->format)
                        @case(\App\Enums\TournamentFormat::SingleElimination)
                            <strong>El que pierde sale:</strong> Cada pareja ganadora avanza a la derecha siguiendo las flechas hasta llegar a la Final. Si hay número impar, algunas parejas descansan (pasan directo) en la primera ronda.
                            @break
                        @case(\App\Enums\TournamentFormat::RoundRobin)
                            <strong>Todos contra todos:</strong> Todas las parejas juegan entre sí. Nadie queda eliminado; el campeón es quien termine #1 en la tabla de posiciones (por victorias y diferencia de puntos).
                            @break
                        @case(\App\Enums\TournamentFormat::Swiss)
                            <strong>Sistema Suizo:</strong> Nadie sale eliminado. Al terminar cada jornada, el sistema empareja automáticamente a parejas con puntaje similar sin repetir rivales.
                            @break
                        @case(\App\Enums\TournamentFormat::GroupStage)
                            <strong>Grupos + Eliminatoria:</strong> Primero juegan todos contra todos dentro de cada grupo; los mejores de cada grupo pasan automáticamente a las llaves finales.
                            @break
                        @case(\App\Enums\TournamentFormat::DoubleElimination)
                            <strong>Con segunda oportunidad:</strong> Quien pierde una vez pasa al Cuadro de Perdedores; solo queda eliminado tras perder 2 partidas.
                            @break
                        @default
                            Formato personalizado por fases.
                    @endswitch
                </p>
            </div>
            <div class="flex flex-wrap gap-2 text-[11px] font-bold shrink-0">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#16583D] text-white">Avanza / Ganó</span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border-2 border-red-500 text-red-600 dark:text-red-400">En vivo</span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-dashed border-[#D4AF37] bg-[#D4AF37]/15">Pasa directo</span>
            </div>
        </div>

        <!-- Visual Round Pipeline -->
        @if($tournament->rounds->isNotEmpty())
            <div class="flex items-center gap-2 overflow-x-auto pb-1">
                <span class="px-2.5 py-1 rounded-lg bg-[#123B2B] text-white text-[11px] font-bold shrink-0">Sorteo ✓</span>
                @foreach($tournament->rounds as $rPipe)
                    <span class="text-xs opacity-40 font-bold">&rarr;</span>
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold shrink-0 {{ $rPipe->status === 'completed' ? 'bg-[#16583D] text-white' : ($rPipe->status === 'in_progress' ? 'bg-[#D4AF37] text-[#123B2B]' : 'bg-[#F7F7F2] dark:bg-[#0B1B14] border') }}">
                        {{ $rPipe->name }}
                    </span>
                @endforeach
                <span class="text-xs opacity-40 font-bold">&rarr;</span>
                <span class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold shrink-0 {{ $tournament->championTeam ? 'bg-[#D4AF37] text-[#123B2B]' : 'border border-dashed opacity-70' }}">
                    {{ $tournament->championTeam ? 'Campeón: '.$tournament->championTeam->name : 'Campeón' }}
                </span>
            </div>
        @endif
    </div>

    <!-- Stage Switcher (prevents rendering 256+ matches simultaneously if multiple stages) -->
    @if($tournament->stages->count() > 1)
        <div class="flex flex-wrap gap-2 no-print">
            @foreach($tournament->stages as $idx => $stage)
                <button type="button" @click="activeStage = {{ $idx }}"
                        :class="activeStage === {{ $idx }} ? 'bg-[#16583D] text-white' : 'bg-white dark:bg-[#10241B] border'"
                        class="px-4 py-2 rounded-xl text-xs font-bold">
                    {{ $stage->name }}
                </button>
            @endforeach
        </div>
    @endif

    <!-- Interactive Bracket Grid -->
    <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4 sm:p-6 overflow-x-auto">
        <div class="origin-top-left transition-transform" :style="'transform: scale(' + zoom + ');'">
            @foreach($tournament->stages as $sIdx => $stage)
                <div x-show="activeStage === {{ $sIdx }}" class="space-y-6">
                    <h2 class="text-lg font-extrabold text-[#123B2B] dark:text-[#D4AF37]">{{ $stage->name }}</h2>

                    @if($stage->groups->isNotEmpty())
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                            @foreach($stage->groups as $group)
                                <div class="rounded-2xl border p-4 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                    <h3 class="font-bold text-sm mb-2">{{ $group->name }}</h3>
                                    <ul class="text-xs space-y-1">
                                        @foreach($group->teams as $gTeam)
                                            <li class="font-semibold">• {{ $gTeam->name }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="flex gap-6 min-w-max pb-4 items-start">
                        @foreach($stage->rounds as $rIdx => $round)
                            @php $nextRound = $stage->rounds->get($rIdx + 1); @endphp
                            <div class="w-72 shrink-0 space-y-3">
                                <div class="px-3 py-2 rounded-xl bg-[#123B2B] text-[#F7F7F2] text-xs font-bold flex justify-between items-center">
                                    <span>{{ $round->name }}</span>
                                    <span class="opacity-70">{{ $round->matches->count() }}</span>
                                </div>

                                <div class="space-y-3">
                                    @foreach($round->matches as $m)
                                        <div class="rounded-2xl border p-3 shadow-xs space-y-1.5 relative {{ $m->status === \App\Enums\MatchStatus::InProgress ? 'b40-live-ring bg-[#F7F7F2] dark:bg-[#0B1B14]' : ($m->is_bye ? 'border-dashed border-[#D4AF37]/60 bg-[#D4AF37]/10' : 'border-[#123B2B]/20 dark:border-white/15 bg-[#F7F7F2] dark:bg-[#0B1B14]') }}"
                                             :class="compact ? 'py-2 text-xs' : ''">
                                            <div class="flex items-center justify-between text-[11px] opacity-75">
                                                <span class="font-mono font-bold">#{{ $m->match_number }} @if($m->is_locked) · BLOQUEADA @endif</span>
                                                <span class="{{ $m->status === \App\Enums\MatchStatus::InProgress ? 'text-red-600 dark:text-red-400 font-extrabold' : '' }}">
                                                    {{ $m->status === \App\Enums\MatchStatus::InProgress ? 'EN VIVO · '.($m->table?->name ?? '') : ($m->table?->name ?? ($m->is_bye ? 'Pasa directo' : $m->status->label())) }}
                                                </span>
                                            </div>

                                            <div class="flex items-center justify-between rounded-lg px-2.5 py-1.5 {{ $m->winner_team_id && $m->winner_team_id === $m->team_a_id ? 'bg-[#16583D] text-white font-bold' : 'bg-white dark:bg-[#10241B]' }}">
                                                <span class="truncate text-xs">{{ $m->teamA?->name ?? 'Por definir' }}</span>
                                                <span class="font-mono font-bold text-xs tabular-nums">{{ $m->is_bye ? 'PASE' : $m->team_a_chicas }}</span>
                                            </div>

                                            @if(! $m->is_bye)
                                                <div class="flex items-center justify-between rounded-lg px-2.5 py-1.5 {{ $m->winner_team_id && $m->winner_team_id === $m->team_b_id ? 'bg-[#16583D] text-white font-bold' : 'bg-white dark:bg-[#10241B]' }}">
                                                    <span class="truncate text-xs">{{ $m->teamB?->name ?? 'Por definir' }}</span>
                                                    <span class="font-mono font-bold text-xs tabular-nums">{{ $m->team_b_chicas }}</span>
                                                </div>
                                            @endif

                                            <div class="pt-1 flex items-center justify-between text-[10px] opacity-75">
                                                @if($nextRound && in_array($tournament->format, [\App\Enums\TournamentFormat::SingleElimination, \App\Enums\TournamentFormat::DoubleElimination, \App\Enums\TournamentFormat::GroupStage], true))
                                                    <span class="font-semibold text-[#16583D] dark:text-[#D4AF37]">
                                                        Ganador &rarr; {{ $nextRound->name }}
                                                    </span>
                                                @elseif($round->name === 'Final' || $round->name === 'Gran Final')
                                                    <span class="font-bold text-[#D4AF37]">Define al Campeón</span>
                                                @else
                                                    <span>Suma para la tabla</span>
                                                @endif

                                                @if($canScore && ! $m->is_bye && $m->team_a_id && $m->team_b_id && ! $m->status->isTerminal())
                                                    <a href="{{ route('scorer.show', [$tournament, $m]) }}" class="font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">
                                                        Anotar
                                                    </a>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Smart Bracket Editor (Locked Pre-Started Matches & Reorganize) -->
    @if($canBrackets && $tournament->teams->count() >= 2)
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-6 no-print"
             x-data="{
                 locks: [{ team_a_id: '', team_b_id: '', table_id: '' }],
                 preview: null,
                 errorMsg: '',
                 addLock() { this.locks.push({ team_a_id: '', team_b_id: '', table_id: '' }); },
                 async runPreview() {
                     this.errorMsg = '';
                     const res = await fetch('{{ route('brackets.reorganize.preview', $tournament) }}', {
                         method: 'POST',
                         headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                         body: JSON.stringify({ locked_pairs: this.locks })
                     });
                     const data = await res.json();
                     this.preview = data;
                 }
             }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-extrabold">Editor inteligente de llaves y partidas en curso</h2>
                    <p class="text-xs opacity-75">Si ya comenzaron partidas físicas en ciertas mesas, bloquéalas aquí y reorganiza automáticamente al resto sin alterarlas.</p>
                </div>
                <form method="POST" action="{{ route('brackets.regenerate', $tournament) }}" class="flex gap-2">
                    @csrf
                    <input type="text" name="draw_seed" placeholder="Nueva semilla (opcional)" class="rounded-lg border px-2.5 py-1.5 text-xs font-mono bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    <button type="submit" class="px-3.5 py-1.5 rounded-lg border border-[#16583D] text-xs font-bold">Resortear cuadro</button>
                </form>
            </div>

            <div class="space-y-3">
                <template x-for="(lock, idx) in locks" :key="idx">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-2 items-center bg-[#F7F7F2] dark:bg-[#0B1B14] p-3 rounded-xl">
                        <select x-model="lock.team_a_id" class="rounded-lg border px-2.5 py-2 text-xs bg-white dark:bg-[#10241B]">
                            <option value="">Pareja A...</option>
                            @foreach($tournament->teams as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                        <select x-model="lock.team_b_id" class="rounded-lg border px-2.5 py-2 text-xs bg-white dark:bg-[#10241B]">
                            <option value="">Pareja B...</option>
                            @foreach($tournament->teams as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                        <select x-model="lock.table_id" class="rounded-lg border px-2.5 py-2 text-xs bg-white dark:bg-[#10241B]">
                            <option value="">Mesa asignada (opcional)</option>
                            @foreach($tournament->tables as $tbl)
                                <option value="{{ $tbl->id }}">{{ $tbl->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" @click="locks.splice(idx, 1)" x-show="locks.length > 1" class="text-xs font-bold text-[#B91C1C]">Quitar</button>
                    </div>
                </template>

                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="addLock()" class="px-3.5 py-2 rounded-xl border text-xs font-bold">+ Otra partida bloqueada</button>
                    <button type="button" @click="runPreview()" class="px-4 py-2 rounded-xl bg-[#123B2B] text-white text-xs font-bold">Vista previa de reorganización</button>
                </div>
            </div>

            <template x-if="preview">
                <div class="rounded-2xl border p-4 space-y-3" :class="preview.valid ? 'border-[#16583D] bg-[#16583D]/10' : 'border-[#B91C1C] bg-[#B91C1C]/10'">
                    <template x-if="!preview.valid">
                        <ul class="list-disc list-inside text-xs text-[#B91C1C] font-semibold">
                            <template x-for="c in preview.conflicts"><li x-text="c"></li></template>
                        </ul>
                    </template>
                    <template x-if="preview.valid">
                        <div class="space-y-3 text-xs">
                            <p class="font-bold text-[#16583D] dark:text-[#D4AF37]">Vista previa compatible lista para aplicar:</p>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <p class="font-bold mb-1">Bloqueadas:</p>
                                    <template x-for="m in preview.locked_matches"><p x-text="m.team_a_name + ' vs ' + m.team_b_name"></p></template>
                                </div>
                                <div>
                                    <p class="font-bold mb-1">Reorganizadas:</p>
                                    <template x-for="m in preview.reorganized_matches"><p x-text="m.team_a_name + ' vs ' + m.team_b_name"></p></template>
                                </div>
                                <div>
                                    <p class="font-bold mb-1">Pase directo (BYE):</p>
                                    <template x-for="b in preview.bye_teams"><p x-text="b.team_name"></p></template>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('brackets.reorganize.apply', $tournament) }}">
                                @csrf
                                <template x-for="(l, i) in locks" :key="i">
                                    <div>
                                        <input type="hidden" :name="'locked_pairs['+i+'][team_a_id]'" :value="l.team_a_id">
                                        <input type="hidden" :name="'locked_pairs['+i+'][team_b_id]'" :value="l.team_b_id">
                                        <input type="hidden" :name="'locked_pairs['+i+'][table_id]'" :value="l.table_id">
                                    </div>
                                </template>
                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-xs">Confirmar y aplicar reorganización</button>
                            </form>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    @endif
</div>
@endsection
