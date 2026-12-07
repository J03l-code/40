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
                        @foreach($stage->rounds as $round)
                            <div class="w-72 shrink-0 space-y-3">
                                <div class="px-3 py-2 rounded-xl bg-[#123B2B] text-[#F7F7F2] text-xs font-bold flex justify-between items-center">
                                    <span>{{ $round->name }}</span>
                                    <span class="opacity-70">{{ $round->matches->count() }}</span>
                                </div>

                                <div class="space-y-3">
                                    @foreach($round->matches as $m)
                                        <div class="rounded-2xl border p-3 shadow-xs space-y-1.5 {{ $m->is_bye ? 'border-dashed border-[#D4AF37]/60 bg-[#D4AF37]/10' : 'border-[#123B2B]/20 dark:border-white/15 bg-[#F7F7F2] dark:bg-[#0B1B14]' }}"
                                             :class="compact ? 'py-2 text-xs' : ''">
                                            <div class="flex items-center justify-between text-[11px] opacity-75">
                                                <span class="font-mono font-bold">#{{ $m->match_number }} @if($m->is_locked) · BLOQUEADA @endif</span>
                                                <span>{{ $m->table?->name ?? ($m->is_bye ? 'Pase directo' : $m->status->label()) }}</span>
                                            </div>

                                            <div class="flex items-center justify-between rounded-lg px-2.5 py-1.5 {{ $m->winner_team_id && $m->winner_team_id === $m->team_a_id ? 'bg-[#16583D] text-white font-bold' : 'bg-white dark:bg-[#10241B]' }}">
                                                <span class="truncate text-xs">{{ $m->teamA?->name ?? 'Por definir' }}</span>
                                                <span class="font-mono font-bold text-xs tabular-nums">{{ $m->is_bye ? 'BYE' : $m->team_a_chicas }}</span>
                                            </div>

                                            @if(! $m->is_bye)
                                                <div class="flex items-center justify-between rounded-lg px-2.5 py-1.5 {{ $m->winner_team_id && $m->winner_team_id === $m->team_b_id ? 'bg-[#16583D] text-white font-bold' : 'bg-white dark:bg-[#10241B]' }}">
                                                    <span class="truncate text-xs">{{ $m->teamB?->name ?? 'Por definir' }}</span>
                                                    <span class="font-mono font-bold text-xs tabular-nums">{{ $m->team_b_chicas }}</span>
                                                </div>
                                            @endif

                                            @if($canScore && ! $m->is_bye && $m->team_a_id && $m->team_b_id && ! $m->status->isTerminal())
                                                <div class="pt-1 flex justify-end">
                                                    <a href="{{ route('scorer.show', [$tournament, $m]) }}" class="text-[11px] font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">
                                                        Abrir marcador
                                                    </a>
                                                </div>
                                            @endif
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
