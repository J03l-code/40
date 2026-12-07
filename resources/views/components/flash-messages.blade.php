<div class="space-y-3 mb-5">
    @if (session('guest_recovery_token'))
        <div class="rounded-xl border-2 border-[#D4AF37] bg-[#123B2B] text-[#F7F7F2] p-4 shadow-sm" role="alert">
            <p class="font-bold text-[#D4AF37] text-sm">Clave privada de recuperación (Modalidad Rápida)</p>
            <p class="text-sm mt-1">Guarda esta clave para continuar administrando tu torneo desde otro dispositivo o vincularlo a tu cuenta:</p>
            <code class="mt-2 inline-block rounded bg-black/40 px-3 py-1.5 font-mono text-base font-bold tracking-wider text-[#D4AF37] select-all">{{ session('guest_recovery_token') }}</code>
        </div>
    @endif

    @if (session('status'))
        <div class="rounded-xl border border-[#16583D]/30 bg-[#16583D]/10 dark:bg-[#16583D]/25 px-4 py-3 text-sm font-medium text-[#123B2B] dark:text-[#D7EFE3]" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if (session('warnings') && is_array(session('warnings')))
        <div class="rounded-xl border border-[#D4AF37]/60 bg-[#D4AF37]/15 px-4 py-3 text-sm text-[#172E24] dark:text-[#F7F7F2]" role="status">
            <p class="font-semibold mb-1">Avisos importantes:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach (session('warnings') as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-[#B91C1C]/40 bg-[#B91C1C]/10 px-4 py-3 text-sm text-[#B91C1C] dark:text-red-300" role="alert">
            <p class="font-semibold mb-1">Revisa los siguientes puntos:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
