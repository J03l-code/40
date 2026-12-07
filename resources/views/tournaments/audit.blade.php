@extends('layouts.app')

@section('title', "Auditoría y Respaldos · {$tournament->name} · J40")

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <h1 class="text-2xl font-extrabold">Auditoría Inmutable y Respaldos de Estado</h1>
        <form method="POST" action="{{ route('snapshots.store', $tournament) }}">
            @csrf
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#16583D] text-white text-xs font-bold">+ Crear copia de respaldo ahora</button>
        </form>
    </div>

    <x-tournament-nav :tournament="$tournament" :member="$member" active="audit" />

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Snapshots -->
        <div class="lg:col-span-5 rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-3">
            <h2 class="text-lg font-extrabold">Instantáneas recuperables</h2>
            <div class="space-y-2.5 text-xs">
                @forelse($snapshots as $snap)
                    <div class="rounded-xl border border-[#123B2B]/15 dark:border-white/10 p-3 flex items-center justify-between gap-2">
                        <div>
                            <p class="font-bold">v{{ $snap->version }} · {{ $snap->trigger_action }}</p>
                            <p class="opacity-70">{{ ec_datetime($snap->created_at) }} · SHA-256 {{ Str::limit($snap->checksum, 12, '') }}</p>
                        </div>
                        <form method="POST" action="{{ route('snapshots.restore', [$tournament, $snap]) }}" onsubmit="return confirm('¿Restaurar el torneo al estado exacto de esta copia?')">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#123B2B] text-white font-bold">Restaurar</button>
                        </form>
                    </div>
                @empty
                    <p class="opacity-70">No hay instantáneas guardadas aún.</p>
                @endforelse
            </div>
        </div>

        <!-- Audit Log -->
        <div class="lg:col-span-7 rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-5 space-y-3">
            <h2 class="text-lg font-extrabold">Registro histórico de eventos y correcciones</h2>
            <div class="space-y-2 text-xs max-h-[520px] overflow-y-auto">
                @foreach($logs as $log)
                    <div class="rounded-xl bg-[#F7F7F2] dark:bg-[#0B1B14] p-3 space-y-1">
                        <div class="flex justify-between font-bold">
                            <span>{{ $log->action }}</span>
                            <span class="font-mono opacity-70">{{ ec_datetime($log->created_at, 'd/m/Y H:i:s') }}</span>
                        </div>
                        <p class="opacity-80">Usuario: {{ $log->actor_name }} @if($log->reason) · Motivo: {{ $log->reason }} @endif</p>
                    </div>
                @endforeach
            </div>
            {{ $logs->links() }}
        </div>
    </div>
</div>
@endsection
