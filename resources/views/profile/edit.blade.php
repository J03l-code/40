@extends('layouts.app')

@section('title', 'Mi Perfil y Seguridad · J40')

@section('content')
<div class="max-w-4xl mx-auto space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold">Perfil y Seguridad</h1>
            <p class="text-sm text-[#172E24]/75 dark:text-white/75">Administra tus datos, preferencias visuales, sesiones activas y privacidad.</p>
        </div>
        <a href="{{ route('profile.export') }}" class="px-4 py-2.5 rounded-xl border border-[#16583D] text-[#16583D] dark:text-[#D4AF37] dark:border-[#D4AF37] text-sm font-bold">
            Exportar mis datos (JSON)
        </a>
    </div>

    @if(! $user->hasVerifiedEmail())
        <div class="rounded-2xl border border-[#D4AF37]/60 bg-[#D4AF37]/15 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <span class="text-sm font-medium">Tu correo aún no ha sido verificado.</span>
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#16583D] text-white text-xs font-bold">Reenviar verificación</button>
            </form>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Profile & Settings -->
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-4">
            <h2 class="text-lg font-bold">Datos personales y preferencias</h2>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-sm font-bold mb-1">Nombre</label>
                    <input name="name" type="text" required value="{{ old('name', $user->name) }}"
                           class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Correo electrónico</label>
                    <input name="email" type="email" required value="{{ old('email', $user->email) }}"
                           class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-bold mb-1">Tema</label>
                        <select name="theme" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3 py-2.5">
                            <option value="system" @selected($settings->theme === 'system')>Sistema</option>
                            <option value="light" @selected($settings->theme === 'light')>Claro</option>
                            <option value="dark" @selected($settings->theme === 'dark')>Oscuro</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-bold mb-1">Zona horaria</label>
                        <select name="timezone" class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3 py-2.5">
                            <option value="America/Guayaquil" @selected($settings->timezone === 'America/Guayaquil')>Ecuador (Guayaquil / Quito)</option>
                            <option value="Pacific/Galapagos" @selected($settings->timezone === 'Pacific/Galapagos')>Ecuador (Galápagos)</option>
                            <option value="UTC" @selected($settings->timezone === 'UTC')>UTC</option>
                        </select>
                    </div>
                </div>
                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="sound_enabled" value="1" @checked($settings->sound_enabled)>
                        <span>Activar sonidos suaves de confirmación</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="reduced_motion" value="1" @checked($settings->reduced_motion)>
                        <span>Preferir movimiento reducido</span>
                    </label>
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">Guardar cambios</button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-4">
            <h2 class="text-lg font-bold">Cambiar contraseña</h2>
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-sm font-bold mb-1">Contraseña actual</label>
                    <input name="current_password" type="password" required class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Nueva contraseña</label>
                    <input name="password" type="password" required class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                </div>
                <div>
                    <label class="block text-sm font-bold mb-1">Confirmar nueva contraseña</label>
                    <input name="password_confirmation" type="password" required class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-3.5 py-2.5">
                </div>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#123B2B] text-white font-bold text-sm">Actualizar contraseña</button>
            </form>
        </div>
    </div>

    <!-- Active Sessions -->
    <div class="rounded-2xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h2 class="text-lg font-bold">Sesiones activas</h2>
            <form method="POST" action="{{ route('profile.sessions.revoke') }}" class="flex items-center gap-2">
                @csrf
                <input type="password" name="password" required placeholder="Tu contraseña" class="rounded-lg border border-[#123B2B]/20 dark:border-white/20 px-3 py-1.5 text-xs bg-[#F7F7F2] dark:bg-[#0B1B14]">
                <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-[#16583D] text-white text-xs font-bold">Cerrar otras sesiones</button>
            </form>
        </div>
        <div class="divide-y divide-[#123B2B]/10 dark:divide-white/10 text-sm">
            @forelse($sessions as $sess)
                <div class="py-2.5 flex items-center justify-between gap-4">
                    <div>
                        <p class="font-semibold">{{ $sess['ip_address'] ?? 'IP local' }} @if($sess['is_current']) <span class="text-xs px-2 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">Sesión actual</span> @endif</p>
                        <p class="text-xs text-[#172E24]/65 dark:text-white/60 truncate max-w-md">{{ $sess['user_agent'] }}</p>
                    </div>
                    <span class="text-xs font-mono">{{ ec_datetime($sess['last_active']) }}</span>
                </div>
            @empty
                <p class="text-xs text-[#172E24]/60">No hay sesiones registradas en tabla de base de datos.</p>
            @endforelse
        </div>
    </div>

    <!-- Secure Account Deletion -->
    <div class="rounded-2xl border border-[#B91C1C]/40 bg-[#B91C1C]/5 p-6 space-y-3">
        <h2 class="text-lg font-bold text-[#B91C1C] dark:text-red-300">Eliminar cuenta permanentemente</h2>
        <p class="text-sm">Esta acción deshabilita tu acceso de forma segura. Escribe <strong>ELIMINAR</strong> y confirma con tu contraseña.</p>
        <form method="POST" action="{{ route('profile.destroy') }}" class="flex flex-col sm:flex-row gap-3">
            @csrf
            @method('DELETE')
            <input name="password" type="password" required placeholder="Contraseña actual" class="rounded-xl border border-[#B91C1C]/30 px-3.5 py-2 text-sm bg-white dark:bg-[#0B1B14]">
            <input name="confirm_delete" type="text" required placeholder="Escribe ELIMINAR" class="rounded-xl border border-[#B91C1C]/30 px-3.5 py-2 text-sm bg-white dark:bg-[#0B1B14]">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#B91C1C] text-white font-bold text-sm">Eliminar cuenta</button>
        </form>
    </div>
</div>
@endsection
