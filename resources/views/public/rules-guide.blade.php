@extends('layouts.app')

@section('title', 'Reglamento del Cuarenta Ecuatoriano · J40')

@section('content')
<div class="max-w-4xl mx-auto space-y-8">
    <div class="rounded-3xl felt-surface text-[#F7F7F2] p-8 shadow-md">
        <h1 class="text-3xl font-extrabold">Reglamento del Cuarenta Ecuatoriano</h1>
        <p class="mt-2 text-[#F7F7F2]/85">Referencia configurable utilizada por J40 para validar anotaciones en campeonatos presenciales.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-2">
            <h2 class="font-bold text-lg text-[#123B2B] dark:text-[#D4AF37]">Conceptos fundamentales</h2>
            <ul class="text-sm space-y-2 text-[#172E24]/85 dark:text-white/80">
                <li><strong>Puntos (tantos):</strong> Unidades del marcador dentro de una juego, con objetivo estándar de 40 puntos.</li>
                <li><strong>Juego:</strong> Juego individual ganado al llegar a los 40 puntos reglamentarios.</li>
                <li><strong>Enfrentamiento / Partida:</strong> Serie al mejor de 1, 3 o 5 juegos entre dos parejas.</li>
                <li><strong>Ronda del torneo:</strong> Fase de cruces del campeonato (Preliminares, Cuartos, Semifinal, Final).</li>
                <li><strong>Ronda (jugada):</strong> Recibir 3 o 4 cartas del mismo número o figura al repartir.</li>
            </ul>
        </div>

        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-2">
            <h2 class="font-bold text-lg text-[#123B2B] dark:text-[#D4AF37]">Jugadas y puntajes predeterminados</h2>
            <ul class="text-sm space-y-2 text-[#172E24]/85 dark:text-white/80">
                <li><strong>Caída (+2 pts):</strong> Levantar la carta recién lanzada por el rival con otra del mismo número.</li>
                <li><strong>Limpia (+2 pts):</strong> Dejar la mesa completamente vacía de cartas.</li>
                <li><strong>Caída y limpia (+2 pts):</strong> Hacer caída y barrer la última carta de la mesa en la misma jugada (también configurable a +4 si el torneo lo desea).</li>
                <li><strong>Ronda (+2 pts / +2 pts doble):</strong> Tres o cuatro cartas iguales al inicio de la mano. Desactivada desde 30 puntos por defecto.</li>
                <li><strong>Cartón / Conteo:</strong> A partir de 20 cartas recogidas (6 pts base + 1 por carta adicional, configurable).</li>
            </ul>
        </div>
    </div>

    <div class="rounded-2xl border border-[#D4AF37]/50 bg-[#D4AF37]/10 p-6 space-y-2">
        <h2 class="font-bold text-lg">Regla del 38 ("38 no juega") y desbordamiento desde 36</h2>
        <p class="text-sm leading-relaxed text-[#172E24]/90 dark:text-white/85">
            En el perfil tradicional ecuatoriano, cuando una pareja alcanza los <strong>38 puntos</strong>, ni las limpias, ni la ronda, ni el cartón pueden cerrar el juego: únicamente una <strong>Caída válida</strong> permite completar los 40 puntos. Si una pareja está en 36 y consigue un cartón válido (o si la organización configuró caída y limpia a +4), el marcador cierra exactamente en 40 puntos (ambas opciones son configurables por el organizador al crear el torneo, y quedan versionadas de forma inmutable).
        </p>
    </div>
</div>
@endsection
