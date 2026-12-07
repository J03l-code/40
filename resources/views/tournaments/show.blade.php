@extends('layouts.app')

@section('title', "{$tournament->name} · B40")

@section('content')
@php
    $canManage = $member && $member->hasPermission('manage_tournament');
    $canTables = $member && $member->hasPermission('manage_tables');
    $canScore = $member && $member->hasPermission('score_matches');
    $pct = $tournament->progressPercentage();
@endphp

<div class="space-y-6">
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
            <!-- Suggested Next Match -->
            @if($canTables && $suggestedNext)
                <div class="rounded-2xl border border-[#16583D]/40 bg-[#16583D]/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold text-[#16583D] dark:text-[#D4AF37]">Siguiente enfrentamiento sugerido</p>
                        <p class="font-bold text-sm">Partida #{{ $suggestedNext->match_number }}: {{ $suggestedNext->teamA?->name }} vs {{ $suggestedNext->teamB?->name }}</p>
                    </div>
                    <form method="POST" action="{{ route('tables.auto-assign', $tournament) }}">
                        @csrf
                        <button type="submit" class="px-4 py-2 rounded-xl bg-[#16583D] text-white text-xs font-bold">Auto-asignar mesas libres</button>
                    </form>
                </div>
            @endif

            <!-- Active Matches -->
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold">Partidas en curso o programadas</h2>
                    <a href="{{ route('tournaments.live', $tournament) }}" class="text-xs font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">Ver en vivo</a>
                </div>

                @php
                    $playable = $tournament->matches->whereIn('status', [
                        \App\Enums\MatchStatus::InProgress,
                        \App\Enums\MatchStatus::AwaitingConfirmation,
                        \App\Enums\MatchStatus::Scheduled,
                    ]);
                @endphp

                @forelse($playable as $m)
                    <div class="rounded-xl border border-[#123B2B]/15 dark:border-white/10 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 text-xs">
                                <span class="font-mono font-bold">#{{ $m->match_number }}</span>
                                <span class="font-semibold opacity-75">{{ $m->round?->name }}</span>
                                <span class="px-2 py-0.5 rounded bg-[#16583D]/10 text-[#16583D] dark:text-[#D4AF37] font-bold">
                                    {{ $m->table?->name ?? 'Sin mesa' }}
                                </span>
                                <span class="opacity-70">{{ $m->status->label() }}</span>
                            </div>
                            <p class="font-bold text-base">
                                {{ $m->teamA?->name ?? 'Por definir' }}
                                <span class="font-mono text-[#16583D] dark:text-[#D4AF37] mx-1">{{ $m->team_a_chicas }} - {{ $m->team_b_chicas }}</span>
                                {{ $m->teamB?->name ?? 'Por definir' }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            @if($canTables && $m->table_id === null)
                                <form method="POST" action="{{ route('tables.assign', $tournament) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <input type="hidden" name="match_id" value="{{ $m->id }}">
                                    <select name="table_id" class="rounded-lg border px-2 py-1.5 text-xs bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                        @foreach($tournament->tables->where('status', \App\Enums\TableStatus::Available) as $tbl)
                                            <option value="{{ $tbl->id }}">{{ $tbl->name }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#123B2B] text-white text-xs font-bold">Asignar</button>
                                </form>
                            @endif

                            @if($canScore && $m->team_a_id && $m->team_b_id)
                                <a href="{{ route('scorer.show', [$tournament, $m]) }}"
                                   class="px-4 py-2 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white text-xs font-bold shadow-sm">
                                    Anotar puntos
                                </a>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm opacity-70 py-4 text-center">No hay partidas pendientes o activas en este momento.</p>
                @endforelse
            </div>

            <!-- Tables Management -->
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-extrabold">Mesas ({{ $tournament->tables->count() }}) y Barajas ({{ $tournament->decks_count }})</h2>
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
                                <th class="py-2 text-center">Ch+</th>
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
</div>
@endsection
