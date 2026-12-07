@extends('layouts.app')

@section('title', "Compartir e Invitaciones · {$tournament->name} · J40")

@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-extrabold">Compartir Torneo e Invitaciones con Roles</h1>
    <x-tournament-nav :tournament="$tournament" :member="$member" active="share" />

    @if(session('created_invite_url'))
        <div class="rounded-2xl border-2 border-[#D4AF37] bg-[#123B2B] text-white p-6 grid grid-cols-1 md:grid-cols-3 gap-5 items-center">
            <div class="md:col-span-2 space-y-2">
                <p class="text-xs font-bold text-[#D4AF37]">Nueva invitación generada · Código {{ session('created_invite_code') }}</p>
                <p class="text-sm">Comparte este enlace o código QR únicamente con la persona autorizada:</p>
                <input type="text" readonly value="{{ session('created_invite_url') }}" class="w-full rounded-lg bg-black/30 px-3 py-2 font-mono text-xs select-all">
            </div>
            <div class="bg-white p-2 rounded-xl justify-self-center">
                {!! session('created_invite_qr') !!}
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Read-only Sharing -->
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-4">
            <h2 class="text-lg font-extrabold">Acceso público de solo lectura</h2>
            <p class="text-xs opacity-75">Quienes entren con este código o QR solo podrán ver llaves y resultados en vivo; nunca podrán editar ni anotar puntos.</p>
            <div class="flex flex-col sm:flex-row gap-4 items-center">
                <div class="bg-white p-2.5 rounded-xl border">{!! $publicQrSvg !!}</div>
                <div class="space-y-2 flex-1 w-full">
                    <p class="text-xs font-bold">Código de acceso: <code class="font-mono text-sm text-[#16583D] dark:text-[#D4AF37]">{{ $tournament->access_code }}</code></p>
                    <input id="share-url-input" type="text" readonly value="{{ $publicUrl }}" class="w-full rounded-lg border px-3 py-2 text-xs font-mono bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" onclick="navigator.clipboard.writeText('{{ $publicUrl }}')" class="px-3 py-1.5 rounded-lg bg-[#16583D] text-white text-xs font-bold">Copiar enlace</button>
                        <a href="https://wa.me/?text={{ urlencode("Sigue en vivo el campeonato {$tournament->name} (Código {$tournament->access_code}): {$publicUrl}") }}" target="_blank" rel="noopener" class="px-3 py-1.5 rounded-lg border text-xs font-bold">WhatsApp</a>
                        <a href="mailto:?subject={{ urlencode($tournament->name) }}&body={{ urlencode("Sigue el torneo en vivo: {$publicUrl}") }}" class="px-3 py-1.5 rounded-lg border text-xs font-bold">Correo</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Role-based Invitations -->
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-4">
            <h2 class="text-lg font-extrabold">Crear invitación para Juez / Coorganizador</h2>
            <form method="POST" action="{{ route('invitations.store', $tournament) }}" class="space-y-3 text-sm">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Rol asignado</label>
                        <select name="role" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                            <option value="judge">Juez / Anotador</option>
                            <option value="co_organizer">Coorganizador</option>
                            <option value="participant">Participante</option>
                            <option value="spectator">Espectador VIP (torneo privado)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Etiqueta (ej. Juez Mesa 1)</label>
                        <input name="label" type="text" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold mb-1">Expira en (horas)</label>
                        <input name="expires_hours" type="number" min="1" max="720" value="48" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                    <div>
                        <label class="block text-xs font-bold mb-1">Usos máximos</label>
                        <input name="max_uses" type="number" min="1" max="500" placeholder="Ilimitado" class="w-full rounded-lg border px-3 py-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Restringir a mesas específicas (opcional, para jueces)</label>
                    <div class="flex flex-wrap gap-3 text-xs">
                        @foreach($tournament->tables as $tbl)
                            <label class="inline-flex items-center gap-1.5">
                                <input type="checkbox" name="assigned_table_ids[]" value="{{ $tbl->id }}">
                                <span>{{ $tbl->name }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">Generar invitación segura</button>
            </form>
        </div>
    </div>

    <!-- Active Invitations Table -->
    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-3">
        <h2 class="text-lg font-extrabold">Invitaciones emitidas</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead>
                    <tr class="border-b border-[#123B2B]/15 dark:border-white/15">
                        <th class="py-2">Código</th><th class="py-2">Etiqueta</th><th class="py-2">Rol</th><th class="py-2">Usos</th><th class="py-2">Estado</th><th class="py-2 text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#123B2B]/10 dark:divide-white/10">
                    @foreach($tournament->invitations as $inv)
                        <tr>
                            <td class="py-2 font-mono font-bold">{{ $inv->short_code }}</td>
                            <td class="py-2">{{ $inv->label }}</td>
                            <td class="py-2">{{ $inv->role->label() }}</td>
                            <td class="py-2">{{ $inv->uses_count }} / {{ $inv->max_uses ?? '∞' }}</td>
                            <td class="py-2">{{ $inv->isValid() ? 'Vigente' : 'Inactiva / Revocada' }}</td>
                            <td class="py-2 text-right">
                                @if($inv->isValid())
                                    <form method="POST" action="{{ route('invitations.revoke', [$tournament, $inv]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-[#B91C1C] font-bold hover:underline">Revocar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
