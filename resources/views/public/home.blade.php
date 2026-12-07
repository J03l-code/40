@extends('layouts.app')

@section('title', 'B40 — Organizador Profesional de Torneos de Cuarenta Ecuatoriano')

@section('content')
<div class="space-y-16">
    <!-- Hero Section -->
    <section class="felt-surface rounded-3xl p-6 sm:p-10 lg:p-14 text-[#F7F7F2] shadow-lg ring-1 ring-[#D4AF37]/30 relative overflow-hidden">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
            <div class="lg:col-span-7 space-y-6">
                <div class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3.5 py-1.5 text-xs font-bold tracking-wide text-[#D4AF37] border border-[#D4AF37]/30">
                    <span class="h-2 w-2 rounded-full bg-[#D4AF37]"></span>
                    Plataforma para campeonatos presenciales en Ecuador
                </div>

                <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight">
                    El Cuarenta ecuatoriano, llevado al siguiente nivel.
                </h1>

                <p class="text-base sm:text-lg text-[#F7F7F2]/85 max-w-2xl leading-relaxed">
                    Organiza campeonatos reales con llaves matemáticamente exactas, control de mesas y barajas, marcador digital con reglas de caída, limpia, ronda y 38, y resultados en vivo para celular o pantalla gigante.
                </p>

                <div class="flex flex-col sm:flex-row gap-3 pt-2">
                    <a href="{{ route('tournaments.create') }}"
                       class="inline-flex items-center justify-center px-6 py-3.5 rounded-2xl bg-[#D4AF37] hover:bg-[#c49f2d] text-[#123B2B] font-extrabold text-base shadow-md transition-colors">
                        Crear Torneo Ahora
                    </a>
                    <a href="{{ route('tournaments.quick') }}"
                       class="inline-flex items-center justify-center px-5 py-3.5 rounded-2xl bg-white/10 hover:bg-white/20 text-[#F7F7F2] font-bold text-base border border-white/20 transition-colors">
                        Torneo Rápido sin Registro
                    </a>
                </div>

                <!-- Join by Code Form -->
                <form method="POST" action="{{ route('join.submit') }}" class="pt-4 max-w-md">
                    @csrf
                    <label for="home-access-code" class="block text-xs font-bold text-[#D4AF37] mb-1.5">
                        ¿Tienes un código de torneo o invitación?
                    </label>
                    <div class="flex gap-2">
                        <input id="home-access-code" name="code" type="text" required
                               placeholder="Ej. B40-7K2M9 o INV-..."
                               class="flex-1 rounded-xl bg-black/30 border border-white/25 px-4 py-3 text-sm font-mono uppercase text-white placeholder:text-white/50 focus:outline-none focus:ring-2 focus:ring-[#D4AF37]">
                        <button type="submit"
                                class="px-5 py-3 rounded-xl bg-[#16583D] hover:bg-[#1b6e4c] text-white font-bold text-sm border border-[#D4AF37]/40 shrink-0">
                            Unirse
                        </button>
                    </div>
                </form>
            </div>

            <!-- Clearly Labeled Demo Preview -->
            <div class="lg:col-span-5">
                <div class="rounded-2xl bg-[#0B1B14]/90 border border-[#D4AF37]/40 p-5 shadow-2xl space-y-4">
                    <div class="flex items-center justify-between border-b border-white/10 pb-3">
                        <div>
                            <span class="inline-block rounded-md bg-[#D4AF37]/20 text-[#D4AF37] text-[11px] font-bold px-2 py-0.5 mb-1">
                                Vista demostrativa (datos de ejemplo)
                            </span>
                            <h2 class="text-sm font-bold text-white">Copa Fiestas de Quito · Mesa 1</h2>
                        </div>
                        <span class="text-xs font-mono text-emerald-300">Chica 2 de 3</span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-center">
                        <div class="rounded-xl bg-[#123B2B] p-3.5 border border-white/10">
                            <p class="text-xs text-white/75 truncate font-semibold">ALY y Jorgito</p>
                            <p class="text-4xl font-extrabold tabular-nums text-[#F7F7F2] my-1">38</p>
                            <p class="text-[11px] font-bold text-[#D4AF37]">1 Chica ganada</p>
                            <p class="mt-1 text-[10px] text-amber-300">En 38: cierra solo con caída</p>
                        </div>
                        <div class="rounded-xl bg-[#123B2B] p-3.5 border border-white/10">
                            <p class="text-xs text-white/75 truncate font-semibold">Katita y Huguito</p>
                            <p class="text-4xl font-extrabold tabular-nums text-[#F7F7F2] my-1">32</p>
                            <p class="text-[11px] font-bold text-white/75">0 Chicas ganadas</p>
                            <p class="mt-1 text-[10px] text-white/50">Ronda desactivada (≥30)</p>
                        </div>
                    </div>

                    <div class="rounded-xl bg-white/5 p-3 text-xs space-y-1.5 text-white/80">
                        <div class="flex justify-between">
                            <span>Preliminar · 7 Parejas</span>
                            <span class="text-[#D4AF37] font-semibold">1 BYE equilibrado</span>
                        </div>
                        <div class="flex justify-between">
                            <span>Mesas activas: 2 / Barajas: 2</span>
                            <span class="text-emerald-300">Sincronizado</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Active Public Tournaments if any -->
    @if($publicTournaments->isNotEmpty())
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-2xl font-extrabold">Campeonatos públicos recientes</h2>
                <a href="{{ route('join.form') }}" class="text-sm font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">Buscar por código</a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @foreach($publicTournaments as $pt)
                    <a href="{{ route('tournaments.show', $pt) }}" class="block rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 hover:border-[#16583D] transition-colors shadow-sm">
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <span class="text-xs font-mono font-bold px-2 py-0.5 rounded bg-[#16583D]/10 text-[#16583D] dark:text-[#D4AF37]">{{ $pt->access_code }}</span>
                            <span class="text-xs font-semibold text-[#172E24]/70 dark:text-white/70">{{ $pt->status->label() }}</span>
                        </div>
                        <h3 class="font-bold text-lg truncate">{{ $pt->name }}</h3>
                        <p class="text-sm text-[#172E24]/75 dark:text-white/75 mt-1">{{ $pt->teams_count }} parejas · {{ $pt->format->label() }}</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <!-- Features Grid -->
    <section class="space-y-6">
        <div class="max-w-2xl">
            <h2 class="text-2xl sm:text-3xl font-extrabold">Diseñado para mesas reales de Cuarenta</h2>
            <p class="text-[#172E24]/80 dark:text-white/75 mt-2">Cada cálculo, cruce y anotación está respaldado por base de datos relacional y transacciones atómicas.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @php
                $features = [
                    ['title' => 'Motor Matemático Exacto', 'desc' => 'Eliminación directa, Todos contra todos, Sistema suizo con solver sin revanchas, Fase de grupos y Doble eliminación real para cualquier número de parejas.'],
                    ['title' => 'Edición con Partidas Bloqueadas', 'desc' => '¿Ya empezaron a jugar en Mesa 1 y Mesa 2? Bloquea esas partidas en curso y reorganiza automáticamente al resto sin destruir el cuadro.'],
                    ['title' => 'Reglamento Ecuatoriano Configurable', 'desc' => 'Caída, limpia, caída y limpia, ronda, regla de los 30, regla del 38 (solo caída), cartón, zapatero y modo rápido o reglamentario.'],
                    ['title' => 'Marcador Móvil con Respaldo Offline', 'desc' => 'Pensado para usar en el celular junto a la mesa. Si cae la señal, guarda jugadas pendientes localmente y sincroniza sin duplicar puntos.'],
                    ['title' => 'Mesas, Barajas y Turnos', 'desc' => 'Controla simultaneidad real según mesas y barajas físicas disponibles. Sugiere el siguiente enfrentamiento apenas queda una mesa libre.'],
                    ['title' => 'Pantalla Gigante, QR y Exportación', 'desc' => 'Proyecta el torneo en TV sin sesión abierta, comparte por QR con permisos separados y exporta a Excel, CSV, PDF y certificados de campeón.'],
                ];
            @endphp
            @foreach($features as $f)
                <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 shadow-sm">
                    <h3 class="font-bold text-lg text-[#123B2B] dark:text-[#D4AF37]">{{ $f['title'] }}</h3>
                    <p class="text-sm text-[#172E24]/80 dark:text-white/75 mt-2 leading-relaxed">{{ $f['desc'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <!-- How to Organize -->
    <section id="como-funciona" class="rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-10 space-y-6">
        <h2 class="text-2xl sm:text-3xl font-extrabold">Cómo organizar tu campeonato en 4 pasos</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="space-y-2">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#16583D] text-white font-bold text-sm">1</span>
                <h3 class="font-bold">Registra parejas</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75">Ingresa parejas una a una o importa todo el listado desde texto o CSV. No exige que los jugadores tengan cuenta.</p>
            </div>
            <div class="space-y-2">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#16583D] text-white font-bold text-sm">2</span>
                <h3 class="font-bold">Elige formato y reglas</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75">Usa nuestro asistente según tus mesas, barajas y tiempo disponible, y ajusta el reglamento de tu localidad.</p>
            </div>
            <div class="space-y-2">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#16583D] text-white font-bold text-sm">3</span>
                <h3 class="font-bold">Comparte QR a anotadores</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75">Cada juez anota desde su celular en mesas distintas simultáneamente mientras el público sigue el tablero en vivo.</p>
            </div>
            <div class="space-y-2">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#16583D] text-white font-bold text-sm">4</span>
                <h3 class="font-bold">Corona y exporta</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75">Las llaves avanzan solas hasta la final, determina al campeón y descarga certificados PDF, Excel y estadísticas.</p>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section id="faq" class="space-y-5">
        <h2 class="text-2xl sm:text-3xl font-extrabold">Preguntas frecuentes</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5">
                <h3 class="font-bold">¿Los jugadores deben crearse una cuenta?</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75 mt-1.5">No. Solo el organizador (o en modalidad rápida con clave de recuperación) necesita gestionar el torneo. Los participantes pueden participar con nombres o apodos.</p>
            </div>
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5">
                <h3 class="font-bold">¿Qué pasa si somos 5, 7, 9 o 12 parejas?</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75 mt-1.5">El motor calcula automáticamente las preliminares exactas y distribuye los pases directos (BYE) de manera equilibrada sin crear partidos fantasma.</p>
            </div>
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5">
                <h3 class="font-bold">¿Qué ocurre si nos equivocamos al anotar un punto?</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75 mt-1.5">El anotador puede deshacer la última jugada al instante y el organizador puede corregir resultados pasados con auditoría y verificación de dependencias.</p>
            </div>
            <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5">
                <h3 class="font-bold">¿Incluye apuestas o dinero real?</h3>
                <p class="text-sm text-[#172E24]/80 dark:text-white/75 mt-1.5">No. B40 es exclusivamente una plataforma deportiva y organizativa para administrar campeonatos presenciales de Cuarenta.</p>
            </div>
        </div>
    </section>
</div>
@endsection
