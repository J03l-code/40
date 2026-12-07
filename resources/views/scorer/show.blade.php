@extends('layouts.app')

@section('title', "Marcador #{$match->match_number} · {$tournament->name} · J40")

@section('content')
@php
    $r = $rule;
    $target = $r?->target_points ?? 40;
    $rondaDisabledFrom = $r?->ronda_disabled_from_points ?? 30;
    $rule38 = $r?->rule_38_only_caida ?? true;
    $cartonEnabled = $r?->carton_enabled ?? true;
    $penaltiesEnabled = $r?->penalties_enabled ?? true;
    $defaultMode = $r?->default_scoring_mode ?? 'regulatory';
@endphp

<div class="max-w-4xl mx-auto space-y-5"
     x-data="{
         matchVersion: {{ $match->version }},
         status: '{{ $match->status->value }}',
         statusLabel: '{{ $match->status->label() }}',
         tab: 'final',
         mode: '{{ $defaultMode }}',
         finalWinnerId: {{ $match->team_a_id ?? 'null' }},
         finalPointsA: 40,
         finalPointsB: 0,
         finalChicasA: {{ $match->chicas_to_win }},
         finalChicasB: 0,
         finalizeFullMatch: true,
         teamAChicas: {{ $match->team_a_chicas }},
         teamBChicas: {{ $match->team_b_chicas }},
         chicasToWin: {{ $match->chicas_to_win }},
         gameNumber: {{ $activeGame?->game_number ?? 1 }},
         pointsA: {{ $activeGame?->team_a_points ?? 0 }},
         pointsB: {{ $activeGame?->team_b_points ?? 0 }},
         games: @js($match->games->where('status', '!=', 'voided')->values()),
         events: @js($match->scoreEvents->sortByDesc('id')->take(12)->values()->map(fn($e) => [
             'id' => $e->id,
             'team_name' => $e->team?->name,
             'event_type' => $e->event_type->label(),
             'points_delta' => $e->points_delta,
             'score_after' => $e->team_a_score_after.' - '.$e->team_b_score_after,
             'is_reversed' => $e->is_reversed,
             'time' => ec_datetime($e->created_at, 'H:i:s'),
         ])),
         syncState: navigator.onLine ? 'synced' : 'offline',
         soundOn: window.b40Sound.enabled,
         busy: false,
         errorMsg: '',
         conflictState: null,
         pendingQueueCount: 0,
         customPointsTeamA: 2,
         customPointsTeamB: 2,
         cartonCardsTeamA: {{ $r?->carton_min_cards ?? 20 }},
         cartonCardsTeamB: {{ $r?->carton_min_cards ?? 20 }},
         elapsedSeconds: {{ $match->started_at ? (int) $match->started_at->diffInSeconds(now()) : 0 }},
         async init() {
             setInterval(() => { if (this.status === 'in_progress') this.elapsedSeconds++; }, 1000);
             await this.refreshPendingCount();
             window.addEventListener('online', () => { this.syncState = 'synced'; this.flushOfflineQueue(); });
             window.addEventListener('offline', () => { this.syncState = 'offline'; });
             window.b40CreatePoller({
                 url: '{{ route('api.v1.updates', $tournament) }}',
                 version: {{ $tournament->version }},
                 intervalMs: {{ config('b40.polling.scorer_ms', 2000) }},
                 onStatus: (s) => { if (!this.busy) this.syncState = s; },
                 onUpdate: (data) => {
                     const found = (data.matches || []).find(m => m.id === {{ $match->id }});
                     if (found && found.version > this.matchVersion) {
                         this.matchVersion = found.version;
                         this.status = found.status;
                         this.statusLabel = found.status_label;
                         this.teamAChicas = found.team_a_chicas;
                         this.teamBChicas = found.team_b_chicas;
                         this.gameNumber = found.current_chica;
                         this.pointsA = found.current_points_a;
                         this.pointsB = found.current_points_b;
                     }
                 }
             });
         },
         formatTimer(s) {
             const m = String(Math.floor(s / 60)).padStart(2, '0');
             const sec = String(s % 60).padStart(2, '0');
             return `${m}:${sec}`;
         },
         async refreshPendingCount() {
             try { this.pendingQueueCount = (await window.b40OfflineQueue.list()).length; } catch (_) {}
         },
         async sendScore(teamId, eventType, extra = {}) {
             if (this.busy || this.status === 'completed') return;
             this.errorMsg = '';
             this.busy = true;
             const opUuid = (crypto.randomUUID ? crypto.randomUUID() : 'op-' + Date.now() + '-' + Math.random().toString(16).slice(2));
             const payload = {
                 team_id: teamId,
                 event_type: eventType,
                 operation_uuid: opUuid,
                 expected_version: this.matchVersion,
                 scoring_mode: this.mode,
                 ...extra
             };

             if (!navigator.onLine) {
                 await window.b40OfflineQueue.enqueue({
                     operation_uuid: opUuid,
                     url: '{{ route('scorer.record', [$tournament, $match]) }}',
                     payload,
                     created_at: Date.now(),
                 });
                 await this.refreshPendingCount();
                 this.syncState = 'offline_pending';
                 this.busy = false;
                 return;
             }

             try {
                 const res = await fetch('{{ route('scorer.record', [$tournament, $match]) }}', {
                     method: 'POST',
                     headers: {
                         'Content-Type': 'application/json',
                         'Accept': 'application/json',
                         'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                     },
                     body: JSON.stringify(payload)
                 });
                 const data = await res.json();
                 if (res.status === 409 && data.conflict) {
                     this.conflictState = { message: data.message, server: data.server_state, retryPayload: payload };
                     this.busy = false;
                     return;
                 }
                 if (!res.ok) {
                     this.errorMsg = data.message || 'No se pudo registrar la anotación.';
                     this.busy = false;
                     return;
                 }
                 this.applyServerMatch(data.match);
                 window.b40Sound.chime(data.chica_closed ? 880 : 660);
             } catch (err) {
                 await window.b40OfflineQueue.enqueue({
                     operation_uuid: opUuid,
                     url: '{{ route('scorer.record', [$tournament, $match]) }}',
                     payload,
                     created_at: Date.now(),
                 });
                 await this.refreshPendingCount();
                 this.syncState = 'offline_pending';
             } finally {
                 this.busy = false;
             }
         },
         async flushOfflineQueue() {
             const items = await window.b40OfflineQueue.list();
             for (const item of items) {
                 item.payload.expected_version = null; // Safe idempotent sync after reconnect unless explicit conflict check desired
                 const res = await fetch(item.url, {
                     method: 'POST',
                     headers: {
                         'Content-Type': 'application/json',
                         'Accept': 'application/json',
                         'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                     },
                     body: JSON.stringify(item.payload)
                 });
                 if (res.ok) {
                     const data = await res.json();
                     this.applyServerMatch(data.match);
                     await window.b40OfflineQueue.remove(item.operation_uuid);
                 }
             }
             await this.refreshPendingCount();
             this.syncState = 'synced';
         },
         async undoLast() {
             if (this.busy) return;
             this.busy = true;
             this.errorMsg = '';
             try {
                 const res = await fetch('{{ route('scorer.undo', [$tournament, $match]) }}', {
                     method: 'POST',
                     headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }
                 });
                 const data = await res.json();
                 if (!res.ok) { this.errorMsg = data.message || 'No se pudo deshacer.'; }
                 else { this.applyServerMatch(data.match); }
             } finally { this.busy = false; }
         },
         applyServerMatch(m) {
             if (!m) return;
             this.matchVersion = m.version;
             this.status = m.status;
             this.statusLabel = m.status_label;
             this.teamAChicas = m.team_a_chicas;
             this.teamBChicas = m.team_b_chicas;
             this.games = m.games || [];
             this.events = m.recent_events || [];
             if (m.active_game) {
                 this.gameNumber = m.active_game.game_number;
                 this.pointsA = m.active_game.team_a_points;
                 this.pointsB = m.active_game.team_b_points;
             } else if (m.status === 'completed') {
                 this.pointsA = {{ $target }};
             }
             this.syncState = 'synced';
         },
         acceptServerAndRetry() {
             if (!this.conflictState) return;
             const srv = this.conflictState.server;
             this.matchVersion = srv.server_version;
             this.teamAChicas = srv.team_a_chicas;
             this.teamBChicas = srv.team_b_chicas;
             if (srv.active_game) {
                 this.gameNumber = srv.active_game.game_number;
                 this.pointsA = srv.active_game.team_a_points;
                 this.pointsB = srv.active_game.team_b_points;
             }
             this.conflictState = null;
         }
     }">

    <!-- Top Scoreboard Info Bar -->
    <div class="rounded-2xl felt-surface text-[#F7F7F2] p-4 shadow flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('tournaments.show', $tournament) }}" class="text-xs text-[#D4AF37] font-bold hover:underline">&larr; {{ $tournament->name }}</a>
            <h1 class="text-lg sm:text-xl font-extrabold">
                {{ $match->table?->name ?? 'Sin mesa' }} · {{ $match->round?->name }} · Partida #{{ $match->match_number }}
            </h1>
            <p class="text-xs text-white/75">
                Objetivo: {{ $target }} pts · Gana el primero a {{ $match->chicas_to_win }} juego(s) (Mejor de {{ $match->best_of }})
            </p>
        </div>

        <div class="flex items-center gap-2 text-xs">
            <span class="px-2.5 py-1 rounded-lg bg-black/30 font-mono font-bold" x-text="formatTimer(elapsedSeconds)"></span>
            <span class="px-2.5 py-1 rounded-lg font-bold"
                  :class="syncState === 'synced' ? 'bg-emerald-500/20 text-emerald-200' : 'bg-amber-500/30 text-amber-200'"
                  x-text="syncState === 'synced' ? 'Sincronizado' : (pendingQueueCount > 0 ? 'Pendientes: ' + pendingQueueCount : 'Sin conexión')"></span>
            <button type="button" @click="soundOn = window.b40Sound.toggle()" class="px-2.5 py-1 rounded-lg bg-white/10 font-bold" x-text="soundOn ? 'Sonido: ON' : 'Sonido: OFF'"></button>
        </div>
    </div>

    <!-- Pending Offline Queue Alert -->
    <div x-show="pendingQueueCount > 0" x-cloak class="rounded-xl border border-amber-500 bg-amber-500/15 p-3 flex items-center justify-between text-xs font-bold">
        <span>Hay <span x-text="pendingQueueCount"></span> anotación(es) pendientes en almacenamiento local auxiliar (no confirmadas aún en el servidor).</span>
        <button type="button" @click="flushOfflineQueue()" class="px-3 py-1.5 rounded-lg bg-[#16583D] text-white">Sincronizar ahora</button>
    </div>

    <!-- Error Message -->
    <div x-show="errorMsg" x-cloak class="rounded-xl border border-[#B91C1C] bg-[#B91C1C]/10 p-3 text-sm font-semibold text-[#B91C1C] dark:text-red-300" x-text="errorMsg"></div>

    <!-- Conflict Modal -->
    <div x-show="conflictState" x-cloak class="rounded-2xl border-2 border-[#D4AF37] bg-[#123B2B] text-white p-5 space-y-3 shadow-lg">
        <p class="font-extrabold text-[#D4AF37]">Conflicto de concurrencia detectado</p>
        <p class="text-sm" x-text="conflictState?.message"></p>
        <div class="flex gap-2">
            <button type="button" @click="acceptServerAndRetry()" class="px-4 py-2 rounded-xl bg-[#D4AF37] text-[#123B2B] font-bold text-xs">Sincronizar estado del servidor</button>
        </div>
    </div>

    <!-- Mode Switcher & Juego Indicator -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap rounded-xl border border-[#123B2B]/20 dark:border-white/15 bg-white dark:bg-[#10241B] p-1 text-xs font-bold gap-1">
            <button type="button" @click="tab = 'final'" :class="tab === 'final' ? 'bg-[#16583D] text-white' : ''" class="px-3.5 py-2 rounded-lg">Resultado Final</button>
            <button type="button" @click="tab = 'detailed'; mode = 'quick'" :class="tab === 'detailed' && mode === 'quick' ? 'bg-[#16583D] text-white' : ''" class="px-3.5 py-2 rounded-lg">Punto a punto (Rápido)</button>
            <button type="button" @click="tab = 'detailed'; mode = 'regulatory'" :class="tab === 'detailed' && mode === 'regulatory' ? 'bg-[#16583D] text-white' : ''" class="px-3.5 py-2 rounded-lg">Reglamentario (Caída/38)</button>
        </div>
        <div class="text-sm font-extrabold">
            <span x-show="status !== 'completed'">Juego actual #<span x-text="gameNumber"></span></span>
            <span x-show="status === 'completed'" class="text-[#16583D] dark:text-[#D4AF37]">Partida Finalizada</span>
        </div>
    </div>

    <!-- SIMPLE FINAL SCORE FORM (Default) -->
    @if($match->teamA && $match->teamB)
        <div x-show="tab === 'final' && status !== 'completed'" class="rounded-3xl border border-[#123B2B]/20 dark:border-white/15 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
            <div>
                <h2 class="text-xl font-extrabold">Anotar resultado final</h2>
                <p class="text-xs opacity-75 mt-0.5">Elige quién ganó, escribe los puntos finales y guarda en un solo paso.</p>
            </div>

            <form method="POST" action="{{ route('scorer.final', [$tournament, $match]) }}" class="space-y-5">
                @csrf
                <input type="hidden" name="winner_team_id" :value="finalWinnerId">

                <!-- Choose Winner -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <button type="button"
                            @click="finalWinnerId = {{ $match->teamA->id }}; if (finalPointsA < {{ $target }}) finalPointsA = {{ $target }}; finalChicasA = {{ $match->chicas_to_win }}; finalChicasB = 0;"
                            :class="finalWinnerId === {{ $match->teamA->id }} ? 'border-[#16583D] bg-[#16583D] text-white ring-2 ring-[#D4AF37]' : 'border-[#123B2B]/20 bg-[#F7F7F2] dark:bg-[#0B1B14]'"
                            class="rounded-2xl border-2 p-4 text-left transition-colors">
                        <span class="text-[11px] font-bold uppercase opacity-80">Ganador</span>
                        <p class="text-lg font-extrabold truncate">{{ $match->teamA->name }}</p>
                        <p class="text-xs opacity-80 truncate">{{ $match->teamA->players->pluck('name')->join(' y ') }}</p>
                    </button>

                    <button type="button"
                            @click="finalWinnerId = {{ $match->teamB->id }}; if (finalPointsB < {{ $target }}) finalPointsB = {{ $target }}; finalChicasB = {{ $match->chicas_to_win }}; finalChicasA = 0;"
                            :class="finalWinnerId === {{ $match->teamB->id }} ? 'border-[#16583D] bg-[#16583D] text-white ring-2 ring-[#D4AF37]' : 'border-[#123B2B]/20 bg-[#F7F7F2] dark:bg-[#0B1B14]'"
                            class="rounded-2xl border-2 p-4 text-left transition-colors">
                        <span class="text-[11px] font-bold uppercase opacity-80">Ganador</span>
                        <p class="text-lg font-extrabold truncate">{{ $match->teamB->name }}</p>
                        <p class="text-xs opacity-80 truncate">{{ $match->teamB->players->pluck('name')->join(' y ') }}</p>
                    </button>
                </div>

                <!-- Final Points & Games -->
                <div class="grid grid-cols-2 gap-4">
                    <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4 space-y-3">
                        <p class="font-bold text-sm truncate">{{ $match->teamA->name }}</p>
                        <div>
                            <label class="block text-xs font-bold mb-1">Puntos finales</label>
                            <input type="number" name="team_a_points" x-model.number="finalPointsA" min="0" max="200"
                                   class="w-full rounded-xl border px-3 py-2.5 text-xl font-extrabold text-center tabular-nums bg-white dark:bg-[#10241B]">
                        </div>
                        <div x-show="finalizeFullMatch">
                            <label class="block text-xs font-bold mb-1">Juegos ganados</label>
                            <input type="number" name="team_a_chicas" x-model.number="finalChicasA" min="0" max="10"
                                   class="w-full rounded-xl border px-3 py-2 text-base font-bold text-center tabular-nums bg-white dark:bg-[#10241B]">
                        </div>
                    </div>

                    <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4 space-y-3">
                        <p class="font-bold text-sm truncate">{{ $match->teamB->name }}</p>
                        <div>
                            <label class="block text-xs font-bold mb-1">Puntos finales</label>
                            <input type="number" name="team_b_points" x-model.number="finalPointsB" min="0" max="200"
                                   class="w-full rounded-xl border px-3 py-2.5 text-xl font-extrabold text-center tabular-nums bg-white dark:bg-[#10241B]">
                        </div>
                        <div x-show="finalizeFullMatch">
                            <label class="block text-xs font-bold mb-1">Juegos ganados</label>
                            <input type="number" name="team_b_chicas" x-model.number="finalChicasB" min="0" max="10"
                                   class="w-full rounded-xl border px-3 py-2 text-base font-bold text-center tabular-nums bg-white dark:bg-[#10241B]">
                        </div>
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm font-semibold cursor-pointer">
                    <input type="checkbox" name="finalize_full_match" value="1" x-model="finalizeFullMatch" class="rounded text-[#16583D]">
                    <span>Cerrar toda la partida con este resultado (avanza el ganador automáticamente)</span>
                </label>

                <button type="submit" class="w-full py-4 rounded-2xl bg-[#16583D] hover:bg-[#123B2B] text-white font-extrabold text-base shadow-sm">
                    Guardar resultado final
                </button>
            </form>
        </div>
    @endif

    <!-- Main Two-Team Score Cards (Point-by-point mode) -->
    <div x-show="tab === 'detailed'" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @foreach ([
            ['key' => 'A', 'team' => $match->teamA, 'ptsExpr' => 'pointsA', 'chicasExpr' => 'teamAChicas', 'customVar' => 'customPointsTeamA', 'cartonVar' => 'cartonCardsTeamA'],
            ['key' => 'B', 'team' => $match->teamB, 'ptsExpr' => 'pointsB', 'chicasExpr' => 'teamBChicas', 'customVar' => 'customPointsTeamB', 'cartonVar' => 'cartonCardsTeamB'],
        ] as $side)
            @if($side['team'])
                <div class="rounded-3xl border border-[#123B2B]/20 dark:border-white/15 bg-white dark:bg-[#10241B] p-5 shadow-sm space-y-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-xl font-extrabold leading-tight">{{ $side['team']->name }}</h2>
                            <p class="text-xs opacity-70">{{ $side['team']->players->pluck('name')->join(' y ') }}</p>
                        </div>
                        <div class="text-right">
                            <span class="inline-block px-3 py-1 rounded-xl bg-[#D4AF37]/20 text-[#123B2B] dark:text-[#D4AF37] font-extrabold text-sm tabular-nums">
                                <span x-text="{{ $side['chicasExpr'] }}"></span> / <span x-text="chicasToWin"></span> juegos
                            </span>
                        </div>
                    </div>

                    <div class="rounded-2xl bg-[#123B2B] text-[#F7F7F2] py-5 text-center relative">
                        <p class="text-6xl font-black tabular-nums tracking-tight" x-text="{{ $side['ptsExpr'] }}"></p>
                        <p class="text-xs text-[#D4AF37] font-bold mt-1" x-show="mode === 'regulatory' && {{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }}">
                            En {{ $target - 2 }}: cierra únicamente con Caída
                        </p>
                    </div>

                    <!-- Quick Action Buttons -->
                    <div class="grid grid-cols-2 gap-2.5" x-show="status !== 'completed' && status !== 'awaiting_confirmation'">
                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'caida')" :disabled="busy"
                                class="py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-extrabold text-sm shadow-xs active:scale-95">
                            Caída (+{{ $r?->caida_points ?? 2 }})
                        </button>
                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'limpia')" :disabled="busy || (mode === 'regulatory' && {{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})"
                                class="py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] disabled:opacity-40 text-white font-extrabold text-sm shadow-xs">
                            Limpia (+{{ $r?->limpia_points ?? 2 }})
                        </button>
                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'caida_y_limpia')" :disabled="busy"
                                class="col-span-2 py-3 rounded-xl bg-[#123B2B] hover:bg-black text-[#D4AF37] font-extrabold text-sm border border-[#D4AF37]/40">
                            Caída y Limpia (+{{ $r?->caida_y_limpia_points ?? 4 }})
                        </button>

                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'ronda')"
                                :disabled="busy || (mode === 'regulatory' && ({{ $side['ptsExpr'] }} >= {{ $rondaDisabledFrom }} || ({{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})))"
                                class="py-2.5 rounded-xl border border-[#16583D] font-bold text-xs disabled:opacity-35">
                            Ronda (+{{ $r?->ronda_points ?? 2 }})
                        </button>
                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'ronda_4')"
                                :disabled="busy || (mode === 'regulatory' && ({{ $side['ptsExpr'] }} >= {{ $rondaDisabledFrom }} || ({{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})))"
                                class="py-2.5 rounded-xl border border-[#16583D] font-bold text-xs disabled:opacity-35">
                            4 Iguales (+{{ $r?->ronda_four_cards_points ?? 4 }})
                        </button>

                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'points_quick', { custom_points: 2 })"
                                :disabled="busy || (mode === 'regulatory' && {{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})"
                                class="py-2.5 rounded-xl bg-[#F7F7F2] dark:bg-[#0B1B14] border font-bold text-xs disabled:opacity-35">
                            +2 pts
                        </button>
                        <button type="button" @click="sendScore({{ $side['team']->id }}, 'points_quick', { custom_points: 4 })"
                                :disabled="busy || (mode === 'regulatory' && {{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})"
                                class="py-2.5 rounded-xl bg-[#F7F7F2] dark:bg-[#0B1B14] border font-bold text-xs disabled:opacity-35">
                            +4 pts
                        </button>

                        @if($cartonEnabled)
                            <div class="col-span-2 flex gap-2 items-center pt-1">
                                <input type="number" x-model.number="{{ $side['cartonVar'] }}" min="{{ $r?->carton_min_cards ?? 20 }}" max="40"
                                       class="w-20 rounded-xl border px-2.5 py-2 text-xs font-mono bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                <button type="button" @click="sendScore({{ $side['team']->id }}, 'carton', { cards_count: {{ $side['cartonVar'] }} })"
                                        :disabled="busy || (mode === 'regulatory' && {{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})"
                                        class="flex-1 py-2 rounded-xl border border-[#123B2B]/30 font-bold text-xs disabled:opacity-35">
                                    Cartón (cartas)
                                </button>
                            </div>
                        @endif

                        <div class="col-span-2 flex gap-2 items-center">
                            <input type="number" x-model.number="{{ $side['customVar'] }}" min="1" max="40"
                                   class="w-20 rounded-xl border px-2.5 py-2 text-xs font-mono bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <button type="button" @click="sendScore({{ $side['team']->id }}, 'custom_points', { custom_points: {{ $side['customVar'] }} })"
                                    :disabled="busy || (mode === 'regulatory' && {{ $rule38 ? 'true' : 'false' }} && {{ $side['ptsExpr'] }} >= {{ $target - 2 }})"
                                    class="flex-1 py-2 rounded-xl border font-bold text-xs disabled:opacity-35">
                                Puntos personalizados
                            </button>
                            @if($penaltiesEnabled)
                                <button type="button" @click="sendScore({{ $side['team']->id }}, 'penalty', { custom_points: 2 })" :disabled="busy"
                                        class="px-3 py-2 rounded-xl bg-[#B91C1C]/15 text-[#B91C1C] font-bold text-xs">
                                    -2 Pen.
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    <!-- Undo & Confirmation Controls -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <button type="button" @click="undoLast()" :disabled="busy || status === 'completed'"
                class="px-4 py-2.5 rounded-xl border border-[#B91C1C]/40 text-[#B91C1C] dark:text-red-300 font-bold text-sm disabled:opacity-40">
            Deshacer última anotación
        </button>

        @if($match->status === \App\Enums\MatchStatus::AwaitingConfirmation && $member->hasPermission('confirm_results'))
            <form method="POST" action="{{ route('scorer.confirm', [$tournament, $match]) }}">
                @csrf
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#D4AF37] text-[#123B2B] font-extrabold text-sm shadow">
                    Confirmar resultado oficial y avanzar ganador
                </button>
            </form>
        @endif
    </div>

    <!-- Juegos Summary & Recent Events Ledger -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-2">
            <h3 class="font-bold text-sm">Detalle de juegos</h3>
            <template x-for="g in games" :key="g.game_number">
                <div class="flex justify-between items-center text-xs py-1.5 border-b border-[#123B2B]/10 dark:border-white/10">
                    <span class="font-semibold">Juego #<span x-text="g.game_number"></span> <span x-show="g.is_zapatero" class="text-[#D4AF37] font-bold">(Zapatero)</span></span>
                    <span class="font-mono font-bold" x-text="g.team_a_points + ' - ' + g.team_b_points"></span>
                </div>
            </template>
        </div>

        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-2">
            <h3 class="font-bold text-sm">Historial de anotaciones</h3>
            <div class="max-h-48 overflow-y-auto space-y-1.5 text-xs">
                <template x-for="ev in events" :key="ev.id">
                    <div class="flex justify-between items-center py-1 border-b border-[#123B2B]/10 dark:border-white/10" :class="ev.is_reversed ? 'line-through opacity-50' : ''">
                        <span><strong x-text="ev.team_name"></strong> · <span x-text="ev.event_type"></span> (<span x-text="ev.points_delta > 0 ? '+'+ev.points_delta : ev.points_delta"></span>)</span>
                        <span class="font-mono" x-text="ev.score_after"></span>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Administrative Result Correction (Section 27) -->
    @if($canCorrect)
        <div class="rounded-2xl border border-[#123B2B]/20 dark:border-white/15 bg-white dark:bg-[#10241B] p-5 space-y-3">
            <h3 class="font-bold text-sm">Corrección administrativa controlada</h3>
            <p class="text-xs opacity-75">Permite corregir errores graves con auditoría obligatoria. Si el ganador ya avanzó a una partida iniciada, el sistema te advertirá antes de invalidar dependencias.</p>
            <form method="POST" action="{{ route('scorer.correct', [$tournament, $match]) }}" class="grid grid-cols-1 sm:grid-cols-5 gap-2.5 text-xs items-end">
                @csrf
                <div>
                    <label class="block font-bold mb-1">Ganador correcto</label>
                    <select name="winner_team_id" class="w-full rounded-lg border px-2 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                        @if($match->teamA)<option value="{{ $match->teamA->id }}" @selected($match->winner_team_id === $match->teamA->id)>{{ $match->teamA->name }}</option>@endif
                        @if($match->teamB)<option value="{{ $match->teamB->id }}" @selected($match->winner_team_id === $match->teamB->id)>{{ $match->teamB->name }}</option>@endif
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1">Juegos A</label>
                    <input type="number" name="team_a_chicas" value="{{ $match->team_a_chicas }}" min="0" max="10" class="w-full rounded-lg border px-2 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                </div>
                <div>
                    <label class="block font-bold mb-1">Juegos B</label>
                    <input type="number" name="team_b_chicas" value="{{ $match->team_b_chicas }}" min="0" max="10" class="w-full rounded-lg border px-2 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                </div>
                <div class="sm:col-span-2 flex gap-2">
                    <input type="text" name="reason" required placeholder="Motivo obligatorio de corrección..." class="flex-1 rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-[#123B2B] text-white font-bold">Corregir</button>
                </div>
                @if(session('correction_affected'))
                    <div class="sm:col-span-5 rounded-xl bg-amber-500/15 border border-amber-500 p-3 space-y-2">
                        <p class="font-bold">Partidas dependientes ya iniciadas: {{ collect(session('correction_affected'))->pluck('match_number')->map(fn($n)=>"#$n")->join(', ') }}</p>
                        <label class="inline-flex items-center gap-2 font-bold">
                            <input type="checkbox" name="invalidate_downstream" value="1">
                            <span>Autorizo invalidar y reiniciar las partidas posteriores afectadas</span>
                        </label>
                    </div>
                @endif
            </form>
        </div>
    @endif
</div>
@endsection
