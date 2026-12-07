@extends('layouts.app')

@section('title', ($tournament ? "Configurar: {$tournament->name}" : 'Crear Torneo').' · J40')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <!-- Stepper Header -->
    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-4 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
            <div>
                <h1 class="text-2xl font-extrabold">{{ $tournament ? $tournament->name : 'Nuevo Campeonato de Cuarenta' }}</h1>
                @if($isQuickGuest && !$tournament)
                    <p class="text-xs text-[#D4AF37] font-semibold mt-0.5">Modalidad rápida: recibirás una clave privada para administrar y vincular este torneo después.</p>
                @endif
            </div>
            @if($tournament)
                <span class="font-mono text-xs font-bold px-3 py-1 rounded-lg bg-[#16583D]/10 text-[#16583D] dark:text-[#D4AF37]">{{ $tournament->access_code }}</span>
            @endif
        </div>

        @php
            $steps = [
                1 => 'Información',
                2 => 'Parejas',
                3 => 'Formato',
                4 => 'Reglamento',
                5 => 'Mesas y Barajas',
                6 => 'Revisión',
            ];
        @endphp
        <div class="grid grid-cols-3 sm:grid-cols-6 gap-2">
            @foreach($steps as $sNum => $sLabel)
                @if($tournament)
                    <a href="{{ route('tournaments.wizard.step', [$tournament, $sNum]) }}"
                       class="px-3 py-2 rounded-xl text-center text-xs font-bold transition-colors {{ $step === $sNum ? 'bg-[#16583D] text-white' : ($sNum < $step ? 'bg-[#16583D]/15 text-[#123B2B] dark:text-[#D4AF37]' : 'bg-[#123B2B]/5 dark:bg-white/5 opacity-70') }}">
                        {{ $sNum }}. {{ $sLabel }}
                    </a>
                @else
                    <div class="px-3 py-2 rounded-xl text-center text-xs font-bold {{ $step === $sNum ? 'bg-[#16583D] text-white' : 'bg-[#123B2B]/5 dark:bg-white/5 opacity-60' }}">
                        {{ $sNum }}. {{ $sLabel }}
                    </div>
                @endif
            @endforeach
        </div>
    </div>

    <!-- Step 1: Quick Setup (Default) or Advanced Step-by-Step -->
    @if($step === 1 && !$tournament)
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 space-y-6"
             x-data="{ mode: 'quick' }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-[#123B2B]/10 dark:border-white/10 pb-4">
                <div>
                    <h2 class="text-xl font-extrabold">¿Cómo quieres armar tu campeonato?</h2>
                    <p class="text-xs opacity-75 mt-0.5">Elige la opción rápida para empezar en menos de 1 minuto, o la avanzada si necesitas reglas especiales.</p>
                </div>
                <div class="inline-flex rounded-xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-1 border border-[#123B2B]/15 text-xs font-bold shrink-0">
                    <button type="button" @click="mode = 'quick'"
                            :class="mode === 'quick' ? 'bg-[#16583D] text-white shadow-xs' : 'opacity-75'"
                            class="px-3.5 py-2 rounded-lg transition-colors">
                        Configuración Rápida
                    </button>
                    <button type="button" @click="mode = 'advanced'"
                            :class="mode === 'advanced' ? 'bg-[#16583D] text-white shadow-xs' : 'opacity-75'"
                            class="px-3.5 py-2 rounded-lg transition-colors">
                        Avanzada (6 pasos)
                    </button>
                </div>
            </div>

            <!-- QUICK SETUP (1 STEP) -->
            <form x-show="mode === 'quick'" method="POST" action="{{ route('tournaments.quick-launch') }}" class="space-y-5"
                  x-data="{ qFormat: 'single_elimination', qBestOf: '3' }">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-bold mb-1">Nombre del campeonato *</label>
                        <input name="name" type="text" required value="{{ old('name') }}" placeholder="Ej. Campeonato de Cuarenta del Barrio"
                               class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base">
                    </div>

                    <div>
                        <label class="block text-sm font-bold mb-1">¿Cómo quieren jugar? *</label>
                        <select name="quick_format" x-model="qFormat" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-3 text-sm font-semibold">
                            <option value="single_elimination" selected>Llaves directas (Cuartos, Semis y Final)</option>
                            <option value="group_stage">Grupos iniciales + Semifinales y Final</option>
                            <option value="round_robin">Todos contra todos (Liga)</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-bold mb-1">Mesas (barajas)</label>
                            <input name="tables_count" type="number" min="1" max="64" value="{{ old('tables_count', 2) }}" required
                                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-3 text-sm font-bold">
                        </div>
                        <div>
                            <label class="block text-sm font-bold mb-1">Juegos por partido</label>
                            <select name="best_of" x-model="qBestOf" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-2.5 py-3 text-sm font-semibold">
                                <option value="3" selected>Mejor de 3 (gana 2)</option>
                                <option value="1">1 juego único</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Dynamic Plain-Language Guide for What They Selected -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <div class="rounded-2xl border border-[#16583D]/30 bg-[#16583D]/10 p-3.5 space-y-1">
                        <p class="font-extrabold text-[#123B2B] dark:text-[#D4AF37]" x-text="qFormat === 'single_elimination' ? '¿Qué significa «Llaves directas»?' : (qFormat === 'group_stage' ? '¿Qué significa «Grupos iniciales + Semifinales y Final»?' : '¿Qué significa «Todos contra todos»?')"></p>
                        <p x-show="qFormat === 'single_elimination'" class="opacity-85">
                            El que pierde sale. Las parejas se cruzan directo en llaves (Cuartos, Semifinales, 3er Puesto y Final). Es el modo más rápido. Si son número impar, una pareja descansa en la primera ronda por sorteo.
                        </p>
                        <p x-show="qFormat === 'group_stage'" class="opacity-85">
                            <strong>El torneo completo natural:</strong> primero juegan en grupos todos contra todos para clasificar. Al terminar los grupos, los mejores pasan automáticamente a <strong>Semifinales</strong>, <strong>3er Puesto</strong> y la <strong>Gran Final</strong> hasta coronar al campeón.
                        </p>
                        <p x-show="qFormat === 'round_robin'" class="opacity-85">
                            Todas las parejas juegan contra todas una vez. Nadie sale eliminado rápido y gana quien acumule más victorias en la tabla. Toma más tiempo porque se juegan más partidas.
                        </p>
                    </div>

                    <div class="rounded-2xl border border-[#D4AF37]/40 bg-[#D4AF37]/10 p-3.5 space-y-1">
                        <p class="font-extrabold text-[#123B2B] dark:text-[#D4AF37]" x-text="qBestOf === '3' ? '¿Qué significa «Mejor de 3» (al que gane 2)?' : '¿Qué significa «1 juego único»?'"></p>
                        <p x-show="qBestOf === '3'" class="opacity-85">
                            Para ganar el partido hay que ganar <strong>2 juegos de 40 puntos</strong> (ej. 2-0 o 2-1). Si quedan 1 a 1, juegan un tercer desempate. (En otros lados le dicen "a dos de tres").
                        </p>
                        <p x-show="qBestOf === '1'" class="opacity-85">
                            Cada enfrentamiento se decide en <strong>un solo juego a 40 puntos</strong>. El primero que llega a 40 gana de inmediato. Ideal para torneos muy rápidos.
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-bold mb-1">Anota las parejas (una por línea) *</label>
                    <p class="text-xs opacity-75 mb-2">Escribe los dos nombres separados por coma o con "y". Ej: <code>Ana, Carlos</code> o <code>María y Luis</code>.</p>
                    <textarea name="pairs_text" rows="6" required
                              placeholder="Ana, Carlos&#10;María, Luis&#10;Sofía, Diego&#10;Laura, Pedro"
                              class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-sm font-mono">{{ old('pairs_text') }}</textarea>
                </div>

                <div class="rounded-2xl bg-[#16583D]/10 border border-[#16583D]/25 p-4 text-xs space-y-1">
                    <p class="font-bold text-[#123B2B] dark:text-[#D4AF37]">Reglas que se aplican automáticamente:</p>
                    <p>A 40 puntos · Caída +2 · Limpia +2 · Caída y limpia +2 · Ronda +2 (hasta 30) · En 38 solo vale caída. Luego puedes editar cualquier detalle si hace falta.</p>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="w-full sm:w-auto px-7 py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-extrabold text-base shadow-sm">
                        Armar llaves y empezar ya
                    </button>
                </div>
            </form>

            <!-- ADVANCED STEP 1 -->
            <form x-show="mode === 'advanced'" x-cloak method="POST" enctype="multipart/form-data"
                  action="{{ route('tournaments.store') }}"
                  class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-bold mb-1">Nombre del torneo *</label>
                    <input name="name" type="text" required value="{{ old('name') }}" placeholder="Ej. Campeonato de Cuarenta"
                           class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3">
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Descripción opcional</label>
                    <textarea name="description" rows="2" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-2.5">{{ old('description') }}</textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-bold mb-1">Fecha</label>
                        <input name="event_date" type="date" value="{{ old('event_date', now()->toDateString()) }}"
                               class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-sm font-bold mb-1">Lugar / Sede opcional</label>
                        <input name="venue" type="text" value="{{ old('venue') }}" placeholder="Ej. Casa Barrial"
                               class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-sm font-bold mb-1">Quién puede verlo</label>
                        <select name="visibility" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                            @foreach(\App\Enums\TournamentVisibility::cases() as $vis)
                                <option value="{{ $vis->value }}" @selected(old('visibility', 'public') === $vis->value)>{{ $vis->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Logo o imagen del campeonato (opcional, PNG/JPG/WebP máx 2MB)</label>
                    <input name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="text-sm">
                </div>
                <div class="pt-2 flex justify-end">
                    <button type="submit" class="px-6 py-3 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold">
                        Guardar y seguir a Parejas
                    </button>
                </div>
            </form>
        </div>
    @elseif($step === 1 && $tournament)
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8">
            <h2 class="text-xl font-extrabold mb-4">Paso 1: Datos básicos del campeonato</h2>
            <form method="POST" enctype="multipart/form-data"
                  action="{{ route('tournaments.wizard.update', [$tournament, 1]) }}"
                  class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-bold mb-1">Nombre del torneo *</label>
                    <input name="name" type="text" required value="{{ old('name', $tournament->name) }}" placeholder="Ej. Campeonato de Cuarenta"
                           class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3">
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Descripción opcional</label>
                    <textarea name="description" rows="2" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-2.5">{{ old('description', $tournament->description) }}</textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-bold mb-1">Fecha</label>
                        <input name="event_date" type="date" value="{{ old('event_date', $tournament->event_date?->format('Y-m-d') ?? now()->toDateString()) }}"
                               class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-sm font-bold mb-1">Lugar / Sede opcional</label>
                        <input name="venue" type="text" value="{{ old('venue', $tournament->venue) }}" placeholder="Ej. Casa Barrial"
                               class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                    </div>
                    <div>
                        <label class="block text-sm font-bold mb-1">Quién puede verlo</label>
                        <select name="visibility" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                            @foreach(\App\Enums\TournamentVisibility::cases() as $vis)
                                <option value="{{ $vis->value }}" @selected(old('visibility', $tournament->visibility?->value ?? 'public') === $vis->value)>{{ $vis->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Logo o imagen del campeonato (opcional)</label>
                    <input name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="text-sm">
                </div>
                <div class="pt-2 flex justify-end">
                    <button type="submit" class="px-6 py-3 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold">
                        Guardar y seguir a Parejas
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- Step 2: Participants -->
    @if($step === 2 && $tournament)
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 space-y-5">
                <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-4">
                    <h2 class="text-lg font-extrabold">Registrar pareja</h2>
                    <form method="POST" action="{{ route('teams.store', $tournament) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold mb-1">Jugador 1 *</label>
                            <input name="player_1" type="text" required placeholder="Ej. Ana" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Jugador 2 *</label>
                            <input name="player_2" type="text" required placeholder="Ej. Carlos" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5 text-sm">
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="col-span-2">
                                <label class="block text-xs font-bold mb-1">Nombre de pareja (opcional)</label>
                                <input name="team_name" type="text" placeholder="Auto: Jugador 1 y Jugador 2" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-bold mb-1">Color</label>
                                <input name="color" type="color" value="#16583D" class="w-full h-9 rounded-lg border border-[#123B2B]/25">
                            </div>
                        </div>
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">+ Agregar pareja</button>
                    </form>
                </div>

                <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-3">
                    <h3 class="text-base font-extrabold">Pegar lista de parejas de golpe</h3>
                    <p class="text-xs text-[#172E24]/70 dark:text-white/70">Una pareja por línea: <code>Jugador 1, Jugador 2</code> (también puedes subir un archivo CSV).</p>
                    <form method="POST" enctype="multipart/form-data" action="{{ route('teams.import', $tournament) }}" class="space-y-3">
                        @csrf
                        <textarea name="bulk_text" rows="5" placeholder="Ana, Carlos&#10;María, Luis&#10;Sofía, Diego"
                                  class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3 py-2 text-xs font-mono"></textarea>
                        <input type="file" name="csv_file" accept=".csv,.txt" class="text-xs block w-full">
                        <button type="submit" class="w-full py-2.5 rounded-xl border border-[#16583D] text-[#16583D] dark:text-[#D4AF37] dark:border-[#D4AF37] font-bold text-sm">Cargar lista</button>
                    </form>
                </div>
            </div>

            <div class="lg:col-span-7 rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="text-lg font-extrabold">Parejas inscritas ({{ $tournament->teams->count() }})</h2>
                        <span class="text-xs text-[#172E24]/65 dark:text-white/60">Mínimo 2 parejas</span>
                    </div>
                    @if($tournament->teams->isEmpty())
                        <p class="text-sm text-[#172E24]/65 dark:text-white/65 py-8 text-center">Aún no registras parejas. Agrega o importa el listado a la izquierda.</p>
                    @else
                        <div class="divide-y divide-[#123B2B]/10 dark:divide-white/10 max-h-[430px] overflow-y-auto">
                            @foreach($tournament->teams as $team)
                                <div class="py-2.5 flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="h-3 w-3 rounded-full shrink-0" style="background-color: {{ $team->color ?? '#16583D' }}"></span>
                                        <div class="min-w-0">
                                            <p class="font-bold text-sm truncate">{{ $team->name }} <span class="font-mono text-xs opacity-60">({{ $team->code }})</span></p>
                                            <p class="text-xs text-[#172E24]/70 dark:text-white/70 truncate">{{ $team->players->pluck('name')->join(' · ') }}</p>
                                        </div>
                                    </div>
                                    <form method="POST" action="{{ route('teams.destroy', [$tournament, $team]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-bold text-[#B91C1C] hover:underline px-2 py-1">Quitar</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="pt-4 border-t border-[#123B2B]/10 dark:border-white/10 flex flex-wrap gap-2 justify-between items-center">
                    <a href="{{ route('tournaments.wizard.step', [$tournament, 1]) }}" class="px-4 py-2.5 rounded-xl border border-[#123B2B]/20 text-sm font-semibold">Atrás</a>
                    <div class="flex flex-wrap gap-2">
                        @if($tournament->teams->count() >= 2)
                            <form method="POST" action="{{ route('tournaments.quick-launch-existing', $tournament) }}">
                                @csrf
                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#D4AF37] text-[#123B2B] font-extrabold text-sm shadow-xs">
                                    Armar llaves rápido y empezar
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('tournaments.wizard.step', [$tournament, 3]) }}" class="px-5 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">Configuración avanzada</a>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Step 3: Format + Format Advisor -->
    @if($step === 3 && $tournament)
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 space-y-6"
             x-data="{
                 format: '{{ old('format', $tournament->format->value) }}',
                 advisorOpen: false,
                 priority: 'balanced',
                 availableMinutes: 180,
                 recommendations: @js($advisorOptions ?? []),
                 async fetchAdvice() {
                     const res = await fetch('{{ route('tournaments.advisor') }}', {
                         method: 'POST',
                         headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                         body: JSON.stringify({
                             team_count: {{ max(2, $tournament->teams->count()) }},
                             tables_count: {{ max(1, $tournament->tables->count()) }},
                             decks_count: {{ max(1, $tournament->decks_count) }},
                             available_minutes: Number(this.availableMinutes),
                             priority: this.priority
                         })
                     });
                     const data = await res.json();
                     this.recommendations = data.recommendations || [];
                     this.advisorOpen = true;
                 }
             }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-extrabold">Paso 3: Modalidad del campeonato</h2>
                    <p class="text-xs text-[#172E24]/70 dark:text-white/70">Parejas actuales: <strong>{{ $tournament->teams->count() }}</strong></p>
                </div>
                <button type="button" @click="fetchAdvice()" class="px-4 py-2 rounded-xl border border-[#D4AF37] bg-[#D4AF37]/15 text-sm font-bold">
                    Asistente de recomendación
                </button>
            </div>

            <!-- Format Advisor Box -->
            <div x-show="advisorOpen" x-cloak class="rounded-2xl border border-[#D4AF37]/50 bg-[#D4AF37]/10 p-4 space-y-3">
                <div class="flex flex-wrap gap-3 items-end">
                    <div>
                        <label class="block text-xs font-bold mb-1">Tiempo disponible (min)</label>
                        <input type="number" x-model="availableMinutes" class="w-32 rounded-lg border px-2.5 py-1.5 text-sm bg-white dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Prioridad</label>
                        <select x-model="priority" class="rounded-lg border px-2.5 py-1.5 text-sm bg-white dark:bg-[#0B1B14]">
                            <option value="balanced">Equilibrio</option>
                            <option value="speed">Rapidez</option>
                            <option value="fairness">Máxima equidad</option>
                        </select>
                    </div>
                    <button type="button" @click="fetchAdvice()" class="px-3.5 py-1.5 rounded-lg bg-[#16583D] text-white text-xs font-bold">Recalcular</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <template x-for="rec in recommendations" :key="rec.format">
                        <div class="rounded-xl bg-white dark:bg-[#0B1B14] p-3 border border-[#123B2B]/15 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-sm" x-text="rec.label"></span>
                                <button type="button" @click="format = rec.format" class="text-xs font-bold text-[#16583D] dark:text-[#D4AF37] underline">Elegir</button>
                            </div>
                            <p class="text-xs opacity-80" x-text="rec.reason"></p>
                            <p class="text-[11px] font-mono opacity-70" x-text="'~' + rec.estimate.estimated_minutes + ' min aprox. · Mín ' + rec.guaranteed_games + ' partida(s)'"></p>
                        </div>
                    </template>
                </div>
            </div>

            <form method="POST" action="{{ route('tournaments.wizard.update', [$tournament, 3]) }}" class="space-y-5">
                @csrf
                @php
                    $formatDescriptions = [
                        'single_elimination' => 'El que pierde sale. Rápido y directo hasta la Final.',
                        'round_robin' => 'Todas las parejas juegan contra todas. Gana quien más partidos sume.',
                        'swiss' => 'Todos juegan varias rondas contra rivales de puntaje parecido, sin eliminación temprana.',
                        'group_stage' => 'Primero grupos todos contra todos y luego llaves finales con los mejores.',
                        'double_elimination' => 'Nadie sale con 1 derrota: pasan a perdedores y solo salen con 2 derrotas.',
                        'custom' => 'Grupos configurables con mejores segundos y terceros hacia llaves.',
                    ];
                @endphp
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach(\App\Enums\TournamentFormat::cases() as $fm)
                        <label class="cursor-pointer rounded-2xl border p-4 transition-colors space-y-1"
                               :class="format === '{{ $fm->value }}' ? 'border-[#16583D] bg-[#16583D]/10 ring-2 ring-[#16583D]/30' : 'border-[#123B2B]/15 dark:border-white/10'">
                            <div class="flex items-center gap-2">
                                <input type="radio" name="format" value="{{ $fm->value }}" x-model="format">
                                <span class="font-bold text-sm">{{ $fm->label() }}</span>
                            </div>
                            <p class="text-[11px] opacity-75 pl-5">{{ $formatDescriptions[$fm->value] ?? '' }}</p>
                        </label>
                    @endforeach
                </div>

                <!-- Dynamic Format Options -->
                <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <label class="flex items-center gap-2" x-show="format === 'single_elimination' || format === 'group_stage'">
                        <input type="checkbox" name="third_place_match" value="1" @checked($tournament->format_config['third_place_match'] ?? false)>
                        <span>Incluir partido por el 3er puesto</span>
                    </label>
                    <div x-show="format === 'round_robin'">
                        <label class="block text-xs font-bold mb-1">Vueltas</label>
                        <select name="round_robin_legs" class="w-full rounded-lg border px-3 py-2 bg-white dark:bg-[#10241B]">
                            <option value="1" @selected(($tournament->format_config['round_robin_legs'] ?? 1) == 1)>1 vuelta (todos contra todos una vez)</option>
                            <option value="2" @selected(($tournament->format_config['round_robin_legs'] ?? 1) == 2)>Ida y vuelta (2 vueltas)</option>
                        </select>
                    </div>
                    <div x-show="format === 'swiss'">
                        <label class="block text-xs font-bold mb-1">Número de rondas suizas</label>
                        <input type="number" name="swiss_rounds" min="2" max="15" value="{{ $tournament->format_config['swiss_rounds'] ?? 3 }}" class="w-full rounded-lg border px-3 py-2 bg-white dark:bg-[#10241B]">
                    </div>
                    <div x-show="format === 'group_stage' || format === 'custom'" class="sm:col-span-2 grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-xs font-bold mb-1">Grupos</label>
                            <input type="number" name="group_count" min="2" max="16" value="{{ $tournament->format_config['group_count'] ?? 2 }}" class="w-full rounded-lg border px-2.5 py-1.5 bg-white dark:bg-[#10241B]">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Clasif. por grupo</label>
                            <input type="number" name="qualifiers_per_group" min="1" max="4" value="{{ $tournament->format_config['qualifiers_per_group'] ?? 2 }}" class="w-full rounded-lg border px-2.5 py-1.5 bg-white dark:bg-[#10241B]">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Mejores 2dos</label>
                            <input type="number" name="best_runners_up" min="0" max="4" value="{{ $tournament->format_config['best_runners_up'] ?? 0 }}" class="w-full rounded-lg border px-2.5 py-1.5 bg-white dark:bg-[#10241B]">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Mejores 3ros</label>
                            <input type="number" name="best_thirds" min="0" max="4" value="{{ $tournament->format_config['best_thirds'] ?? 0 }}" class="w-full rounded-lg border px-2.5 py-1.5 bg-white dark:bg-[#10241B]">
                        </div>
                    </div>
                    <label class="flex items-center gap-2" x-show="format === 'double_elimination'">
                        <input type="checkbox" name="double_elim_grand_final_reset" value="1" @checked($tournament->format_config['double_elim_grand_final_reset'] ?? true)>
                        <span>Permitir reinicio de Gran Final si gana el cuadro de perdedores</span>
                    </label>
                </div>

                <div class="flex justify-between">
                    <a href="{{ route('tournaments.wizard.step', [$tournament, 2]) }}" class="px-4 py-2.5 rounded-xl border text-sm font-semibold">Anterior</a>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">Guardar y continuar a Reglamento</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Step 4: Cuarenta Rules -->
    @if($step === 4 && $tournament)
        @php $r = $tournament->activeRule; @endphp
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8">
            <h2 class="text-xl font-extrabold mb-4">Paso 4: Reglamento oficial del Cuarenta</h2>
            <form method="POST" action="{{ route('tournaments.wizard.update', [$tournament, 4]) }}" class="space-y-6 text-sm">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-bold mb-1">Puntos objetivo por juego</label>
                        <input type="number" name="target_points" value="{{ $r?->target_points ?? 40 }}" min="10" max="100" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Formato de juegos</label>
                        <select name="best_of" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <option value="1" @selected(($r?->best_of ?? 3) === 1)>1 juego único</option>
                            <option value="3" @selected(($r?->best_of ?? 3) === 3)>Mejor de 3 juegos (gana 2)</option>
                            <option value="5" @selected(($r?->best_of ?? 3) === 5)>Mejor de 5 juegos (gana 3)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Modo de marcador</label>
                        <select name="default_scoring_mode" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <option value="regulatory" @selected(($r?->default_scoring_mode ?? 'regulatory') === 'regulatory')>Reglamentario (valida 38 y 30)</option>
                            <option value="quick" @selected(($r?->default_scoring_mode ?? 'regulatory') === 'quick')>Marcador rápido</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Caída</label>
                        <input type="number" name="caida_points" value="{{ $r?->caida_points ?? 2 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Limpia</label>
                        <input type="number" name="limpia_points" value="{{ $r?->limpia_points ?? 2 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Caída y limpia</label>
                        <input type="number" name="caida_y_limpia_points" value="{{ $r?->caida_y_limpia_points ?? 2 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Ronda (3)</label>
                        <input type="number" name="ronda_points" value="{{ $r?->ronda_points ?? 2 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Ronda (4)</label>
                        <input type="number" name="ronda_four_cards_points" value="{{ $r?->ronda_four_cards_points ?? 2 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Desactivar Ronda desde (pts)</label>
                        <input type="number" name="ronda_disabled_from_points" value="{{ $r?->ronda_disabled_from_points ?? 30 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Cartón mín. cartas</label>
                        <input type="number" name="carton_min_cards" value="{{ $r?->carton_min_cards ?? 20 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Cartón base (pts)</label>
                        <input type="number" name="carton_base_points" value="{{ $r?->carton_base_points ?? 6 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Cartón +pts por carta extra</label>
                        <input type="number" name="carton_step_points" value="{{ $r?->carton_step_points ?? 1 }}" class="w-full rounded-lg border px-2.5 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="rule_38_only_caida" value="1" @checked($r?->rule_38_only_caida ?? true)>
                        <span>Regla del 38: desde 38 solo una caída válida cierra el juego</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="allow_overflow_from_36" value="1" @checked($r?->allow_overflow_from_36 ?? true)>
                        <span>Si inicia en 36 y supera 40 (ej. +4), cierra en 40</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="carton_enabled" value="1" @checked($r?->carton_enabled ?? true)>
                        <span>Habilitar conteo de Cartón</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="zapatero_enabled" value="1" @checked($r?->zapatero_enabled ?? true)>
                        <span>Registrar Zapatero (rival en 0)</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="penalties_enabled" value="1" @checked($r?->penalties_enabled ?? true)>
                        <span>Permitir penalizaciones</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_confirmation" value="1" @checked($r?->require_confirmation ?? false)>
                        <span>Requerir confirmación del organizador antes de avanzar llaves</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Juegos en Semifinal (opcional)</label>
                        <select name="semifinal_best_of" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <option value="">Usar regla general</option>
                            <option value="1" @selected(($r?->phase_rules['semifinal']['best_of'] ?? null) === 1)>1 juego</option>
                            <option value="3" @selected(($r?->phase_rules['semifinal']['best_of'] ?? null) === 3)>Mejor de 3</option>
                            <option value="5" @selected(($r?->phase_rules['semifinal']['best_of'] ?? null) === 5)>Mejor de 5</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Juegos en Final (opcional)</label>
                        <select name="final_best_of" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <option value="">Usar regla general</option>
                            <option value="1" @selected(($r?->phase_rules['final']['best_of'] ?? null) === 1)>1 juego</option>
                            <option value="3" @selected(($r?->phase_rules['final']['best_of'] ?? null) === 3)>Mejor de 3</option>
                            <option value="5" @selected(($r?->phase_rules['final']['best_of'] ?? null) === 5)>Mejor de 5</option>
                        </select>
                    </div>
                </div>

                <div class="flex justify-between">
                    <a href="{{ route('tournaments.wizard.step', [$tournament, 3]) }}" class="px-4 py-2.5 rounded-xl border font-semibold">Anterior</a>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#16583D] text-white font-bold">Guardar y continuar a Mesas</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Step 5: Resources -->
    @if($step === 5 && $tournament)
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8">
            <h2 class="text-xl font-extrabold mb-4">Paso 5: Mesas, barajas y tiempos</h2>
            <form method="POST" action="{{ route('tournaments.wizard.update', [$tournament, 5]) }}" class="space-y-4 text-sm">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-bold mb-1">Número de mesas disponibles (barajas)</label>
                        <input type="number" name="tables_count" min="1" max="128" value="{{ max(1, $tournament->tables->count()) }}" class="w-full rounded-xl border px-3 py-2.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Número de barajas disponibles</label>
                        <input type="number" name="decks_count" min="1" max="128" value="{{ $tournament->decks_count }}" class="w-full rounded-xl border px-3 py-2.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Límite de partidas simultáneas</label>
                        <input type="number" name="max_simultaneous_matches" min="1" max="128" value="{{ $tournament->max_simultaneous_matches }}" class="w-full rounded-xl border px-3 py-2.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-bold mb-1">Duración estimada por partida (min)</label>
                        <input type="number" name="estimated_match_minutes" min="5" max="180" value="{{ $tournament->estimated_match_minutes }}" class="w-full rounded-xl border px-3 py-2.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Pausa entre partidas (min)</label>
                        <input type="number" name="break_minutes" min="0" max="60" value="{{ $tournament->break_minutes }}" class="w-full rounded-xl border px-3 py-2.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block font-bold mb-1">Jueces disponibles</label>
                        <input type="number" name="judges_available" min="1" max="128" value="{{ $tournament->judges_available }}" class="w-full rounded-xl border px-3 py-2.5 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                </div>
                <div class="flex justify-between pt-2">
                    <a href="{{ route('tournaments.wizard.step', [$tournament, 4]) }}" class="px-4 py-2.5 rounded-xl border font-semibold">Anterior</a>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#16583D] text-white font-bold">Revisar resumen</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Step 6: Review & Confirm -->
    @if($step === 6 && $tournament)
        <div class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 space-y-6">
            <h2 class="text-xl font-extrabold">Paso 6: Revisión final antes de generar llaves</h2>

            @if(!$reviewEstimate)
                <div class="rounded-xl border border-[#B91C1C]/30 bg-[#B91C1C]/10 p-4 text-sm text-[#B91C1C]">
                    Debes registrar al menos 2 parejas en el Paso 2 antes de lanzar el campeonato.
                </div>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4">
                        <p class="text-xs opacity-70 font-bold">Parejas activas</p>
                        <p class="text-2xl font-extrabold tabular-nums">{{ $tournament->teams->count() }}</p>
                    </div>
                    <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4">
                        <p class="text-xs opacity-70 font-bold">Enfrentamientos reales</p>
                        <p class="text-2xl font-extrabold tabular-nums">{{ $reviewEstimate['effective_matches'] }}</p>
                    </div>
                    <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4">
                        <p class="text-xs opacity-70 font-bold">Rondas estimadas</p>
                        <p class="text-2xl font-extrabold tabular-nums">{{ $reviewEstimate['rounds_count'] }}</p>
                    </div>
                    <div class="rounded-2xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-4">
                        <p class="text-xs opacity-70 font-bold">Duración aproximada</p>
                        <p class="text-2xl font-extrabold tabular-nums">~{{ $reviewEstimate['estimated_minutes'] }} min</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 text-sm">
                    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 p-4 space-y-2">
                        <h3 class="font-bold">Resumen de reglamento y recursos</h3>
                        <ul class="space-y-1 text-xs opacity-85">
                            <li>Modalidad: <strong>{{ $tournament->format->label() }}</strong></li>
                            <li>Objetivo: <strong>{{ $tournament->activeRule?->target_points ?? 40 }} pts</strong> · Mejor de <strong>{{ $tournament->activeRule?->best_of ?? 3 }} juegos</strong></li>
                            <li>Regla del 38 (solo caída): <strong>{{ ($tournament->activeRule?->rule_38_only_caida ?? true) ? 'Activa' : 'Desactivada' }}</strong></li>
                            <li>Mesas (barajas): <strong>{{ $tournament->tables->count() }}</strong> mesas / <strong>{{ $tournament->decks_count }}</strong> barajas (máx. {{ $reviewEstimate['effective_simultaneous_slots'] }} simultáneas)</li>
                            @if(isset($reviewEstimate['byes']) && $reviewEstimate['byes'] > 0)
                                <li>Pases directos (BYE) en ronda inicial: <strong>{{ $reviewEstimate['byes'] }}</strong></li>
                            @endif
                        </ul>
                    </div>

                    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 p-4 space-y-2">
                        <h3 class="font-bold">Ventajas y consideraciones</h3>
                        <ul class="list-disc list-inside text-xs space-y-1 text-emerald-800 dark:text-emerald-300">
                            @foreach($reviewEstimate['pros'] ?? [] as $pro)
                                <li>{{ $pro }}</li>
                            @endforeach
                        </ul>
                        <ul class="list-disc list-inside text-xs space-y-1 opacity-75 pt-1">
                            @foreach($reviewEstimate['cons'] ?? [] as $con)
                                <li>{{ $con }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <form method="POST" action="{{ route('tournaments.launch', $tournament) }}" class="pt-4 border-t border-[#123B2B]/10 dark:border-white/10 flex flex-col sm:flex-row gap-3 justify-between items-center">
                    @csrf
                    <input type="text" name="draw_seed" placeholder="Semilla sorteo (opcional, auto si vacío)" class="w-full sm:w-64 rounded-xl border px-3 py-2 text-xs font-mono bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                        <button type="submit" name="launch_mode" value="ready" class="px-5 py-3 rounded-xl border border-[#16583D] text-[#16583D] dark:text-[#D4AF37] dark:border-[#D4AF37] font-bold text-sm">
                            Generar llaves y revisar antes de iniciar
                        </button>
                        <button type="submit" name="launch_mode" value="start" class="px-6 py-3 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold text-sm shadow-sm">
                            Confirmar e Iniciar Campeonato
                        </button>
                    </div>
                </form>
            @endif
        </div>
    @endif
</div>
@endsection
