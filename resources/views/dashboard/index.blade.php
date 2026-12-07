@extends('layouts.app')

@section('title', 'Mi Panel de Torneos · B40')

@section('content')
<div class="space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">Panel de Campeonatos</h1>
            <p class="text-sm text-[#172E24]/75 dark:text-white/75">Retoma exactamente donde dejaste cualquier torneo o crea uno nuevo.</p>
        </div>
        <div class="flex gap-2.5">
            <a href="{{ route('guest.recover.form') }}" class="px-4 py-2.5 rounded-xl border border-[#123B2B]/25 dark:border-white/20 text-sm font-semibold">Vincular torneo rápido</a>
            <a href="{{ route('tournaments.create') }}" class="px-5 py-2.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold text-sm shadow-sm">+ Crear Torneo</a>
        </div>
    </div>

    <!-- Personal Stats -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs font-bold text-[#172E24]/65 dark:text-white/60">Total torneos</p>
            <p class="text-2xl font-extrabold tabular-nums mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs font-bold text-[#172E24]/65 dark:text-white/60">En curso</p>
            <p class="text-2xl font-extrabold tabular-nums text-[#16583D] dark:text-[#D4AF37] mt-1">{{ $stats['active'] }}</p>
        </div>
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs font-bold text-[#172E24]/65 dark:text-white/60">Finalizados</p>
            <p class="text-2xl font-extrabold tabular-nums mt-1">{{ $stats['completed'] }}</p>
        </div>
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs font-bold text-[#172E24]/65 dark:text-white/60">Parejas administradas</p>
            <p class="text-2xl font-extrabold tabular-nums mt-1">{{ $stats['teams_managed'] }}</p>
        </div>
    </div>

    <!-- Search & Filters -->
    <form method="GET" action="{{ route('dashboard') }}" class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4 grid grid-cols-1 sm:grid-cols-4 gap-3">
        <input type="text" name="q" value="{{ $search }}" placeholder="Buscar por nombre, sede o código..."
               class="sm:col-span-2 rounded-xl border border-[#123B2B]/20 dark:border-white/15 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2 text-sm">
        <select name="estado" class="rounded-xl border border-[#123B2B]/20 dark:border-white/15 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3 py-2 text-sm">
            <option value="">Todos los estados</option>
            @foreach(\App\Enums\TournamentStatus::cases() as $st)
                <option value="{{ $st->value }}" @selected($statusFilter === $st->value)>{{ $st->label() }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <select name="formato" class="flex-1 rounded-xl border border-[#123B2B]/20 dark:border-white/15 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3 py-2 text-sm">
                <option value="">Todos los formatos</option>
                @foreach(\App\Enums\TournamentFormat::cases() as $fm)
                    <option value="{{ $fm->value }}" @selected($formatFilter === $fm->value)>{{ $fm->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#16583D] text-white text-sm font-bold">Filtrar</button>
        </div>
    </form>

    @php
        $sections = [
            ['title' => 'Torneos activos', 'items' => $grouped['active']],
            ['title' => 'Torneos pendientes / en configuración', 'items' => $grouped['pending']],
            ['title' => 'Torneos finalizados', 'items' => $grouped['completed']],
            ['title' => 'Como colaborador o juez', 'items' => $collaborating],
            ['title' => 'Archivados', 'items' => $grouped['archived']],
        ];
    @endphp

    @if($tournaments->isEmpty())
        <div class="rounded-3xl border-2 border-dashed border-[#123B2B]/20 dark:border-white/15 p-10 text-center space-y-4">
            <h2 class="text-xl font-bold">Todavía no tienes campeonatos registrados</h2>
            <p class="text-sm text-[#172E24]/75 dark:text-white/75 max-w-md mx-auto">Crea tu primer campeonato de Cuarenta ecuatoriano en pocos pasos o únete a uno existente con su código.</p>
            <a href="{{ route('tournaments.create') }}" class="inline-block px-6 py-3 rounded-xl bg-[#16583D] text-white font-bold">Crear mi primer campeonato</a>
        </div>
    @else
        @foreach($sections as $sec)
            @if($sec['items']->isNotEmpty())
                <section class="space-y-3">
                    <h2 class="text-lg font-extrabold">{{ $sec['title'] }}</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($sec['items'] as $t)
                            @php $pct = $t->progressPercentage(); @endphp
                            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 shadow-sm flex flex-col justify-between gap-4">
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-[#16583D]/10 text-[#16583D] dark:text-[#D4AF37]">{{ $t->access_code }}</span>
                                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-[#123B2B]/10 dark:bg-white/10">{{ $t->status->label() }}</span>
                                    </div>
                                    <h3 class="font-extrabold text-lg leading-snug">{{ $t->name }}</h3>
                                    <p class="text-xs text-[#172E24]/70 dark:text-white/70">
                                        {{ $t->event_date?->format('d/m/Y') ?? 'Sin fecha' }} · {{ $t->teams_count }} parejas · {{ $t->format->label() }}
                                    </p>
                                    @if($t->championTeam)
                                        <p class="text-xs font-bold text-[#D4AF37]">Campeón: {{ $t->championTeam->name }}</p>
                                    @endif
                                    <div class="pt-1">
                                        <div class="flex justify-between text-[11px] font-semibold mb-1">
                                            <span>Progreso</span>
                                            <span class="tabular-nums">{{ $pct }}%</span>
                                        </div>
                                        <div class="h-2 rounded-full bg-[#123B2B]/10 dark:bg-white/10 overflow-hidden">
                                            <div class="h-full bg-[#16583D]" style="width: {{ $pct }}%"></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex gap-2">
                                    <a href="{{ $t->status === \App\Enums\TournamentStatus::Draft ? route('tournaments.wizard.step', [$t, 2]) : route('tournaments.show', $t) }}"
                                       class="flex-1 text-center py-2.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white text-sm font-bold">
                                        Continuar
                                    </a>
                                    <a href="{{ route('tournaments.live', $t) }}" class="px-3.5 py-2.5 rounded-xl border border-[#123B2B]/20 dark:border-white/15 text-sm font-semibold">
                                        En vivo
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        @endforeach
    @endif
</div>
@endsection
