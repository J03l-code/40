@extends('layouts.app')

@section('title', 'Panel Superadministración · J40')

@section('content')
<div class="space-y-8">
    <div>
        <h1 class="text-3xl font-extrabold">Superadministración Global J40</h1>
        <p class="text-sm opacity-75">Control operativo, moderación, incidencias, configuración de marca y auditoría de seguridad.</p>
    </div>

    <!-- Global Metrics -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Usuarios registrados</p>
            <p class="text-2xl font-extrabold tabular-nums">{{ $metrics['users_total'] }}</p>
        </div>
        <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Torneos (En curso / Total)</p>
            <p class="text-2xl font-extrabold tabular-nums">{{ $metrics['tournaments_in_progress'] }} / {{ $metrics['tournaments_total'] }}</p>
        </div>
        <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Parejas / Partidas cerradas</p>
            <p class="text-2xl font-extrabold tabular-nums">{{ $metrics['teams_total'] }} / {{ $metrics['matches_completed'] }}</p>
        </div>
        <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-4">
            <p class="text-xs opacity-70 font-bold">Incidencias abiertas</p>
            <p class="text-2xl font-extrabold tabular-nums text-[#B91C1C]">{{ $metrics['open_incidents'] }}</p>
        </div>
    </div>

    <!-- Global Settings & Maintenance Mode -->
    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-4">
        <h2 class="text-lg font-extrabold">Configuración de marca, límites y modo mantenimiento</h2>
        <form method="POST" action="{{ route('admin.settings.update') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
            @csrf
            <div>
                <label class="block text-xs font-bold mb-1">Nombre de marca</label>
                <input name="brand_name" type="text" required value="{{ $settings['brand_name'] }}" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
            </div>
            <div>
                <label class="block text-xs font-bold mb-1">Eslogan</label>
                <input name="brand_slogan" type="text" required value="{{ $settings['brand_slogan'] }}" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
            </div>
            <div>
                <label class="block text-xs font-bold mb-1">Máximo parejas por torneo</label>
                <input name="max_teams" type="number" min="4" max="512" required value="{{ $settings['max_teams'] }}" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-bold mb-1">Mensaje de mantenimiento</label>
                <input name="maintenance_message" type="text" value="{{ $settings['maintenance_message'] }}" class="w-full rounded-xl border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
            </div>
            <div class="flex items-end justify-between gap-3">
                <label class="inline-flex items-center gap-2 font-bold text-xs">
                    <input type="checkbox" name="maintenance_mode" value="1" @checked($settings['maintenance_mode'])>
                    <span>Modo mantenimiento</span>
                </label>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#16583D] text-white font-bold text-xs">Guardar ajustes</button>
            </div>
        </form>
    </div>

    <!-- Users & Incidents -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-5 space-y-3">
            <h2 class="text-lg font-extrabold">Usuarios recientes</h2>
            <div class="space-y-2 text-xs max-h-96 overflow-y-auto">
                @foreach($users as $u)
                    <div class="flex items-center justify-between border-b border-[#123B2B]/10 pb-2">
                        <div>
                            <p class="font-bold">{{ $u->name }} @if($u->is_superadmin) <span class="text-[#D4AF37]">(Superadmin)</span> @endif</p>
                            <p class="opacity-70">{{ $u->email }}</p>
                        </div>
                        @if(!$u->is_superadmin)
                            <form method="POST" action="{{ route('admin.users.suspension', $u) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-lg font-bold {{ $u->is_suspended ? 'bg-[#16583D] text-white' : 'bg-[#B91C1C]/15 text-[#B91C1C]' }}">
                                    {{ $u->is_suspended ? 'Reactivar' : 'Suspender' }}
                                </button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-5 space-y-3">
            <h2 class="text-lg font-extrabold">Incidencias reportadas</h2>
            <div class="space-y-3 text-xs max-h-96 overflow-y-auto">
                @forelse($incidents as $inc)
                    <div class="rounded-xl border p-3 space-y-2">
                        <div class="flex justify-between font-bold">
                            <span>{{ $inc->title }} ({{ $inc->severity }})</span>
                            <span>{{ $inc->status }}</span>
                        </div>
                        <p class="opacity-80">{{ $inc->description }}</p>
                        <form method="POST" action="{{ route('admin.incidents.resolve', $inc) }}" class="flex gap-2">
                            @csrf
                            <select name="status" class="rounded border px-2 py-1 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                                <option value="investigating">En revisión</option>
                                <option value="resolved">Resuelta</option>
                                <option value="dismissed">Descartada</option>
                            </select>
                            <input type="text" name="resolution_notes" placeholder="Nota de resolución..." class="flex-1 rounded border px-2 py-1 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <button type="submit" class="px-3 py-1 rounded bg-[#16583D] text-white font-bold">Guardar</button>
                        </form>
                    </div>
                @empty
                    <p class="opacity-70">Sin incidencias pendientes.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Security & Audit Logs -->
    <div class="rounded-2xl border bg-white dark:bg-[#10241B] p-5 space-y-3">
        <h2 class="text-lg font-extrabold">Registros globales de seguridad y auditoría</h2>
        <div class="overflow-x-auto max-h-80 overflow-y-auto">
            <table class="w-full text-xs text-left">
                <thead><tr class="border-b"><th class="py-2">Fecha</th><th class="py-2">Acción</th><th class="py-2">Actor</th><th class="py-2">IP</th></tr></thead>
                <tbody class="divide-y">
                    @foreach($logs as $log)
                        <tr>
                            <td class="py-1.5 font-mono">{{ ec_datetime($log->created_at, 'd/m/Y H:i:s') }}</td>
                            <td class="py-1.5 font-bold">{{ $log->action }}</td>
                            <td class="py-1.5">{{ $log->actor_name }}</td>
                            <td class="py-1.5 font-mono">{{ $log->ip_address }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
