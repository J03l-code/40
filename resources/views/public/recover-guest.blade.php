@extends('layouts.app')

@section('title', 'Recuperar torneo rápido · J40')

@section('content')
<div class="max-w-lg mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold">Recuperar torneo en modalidad rápida</h1>
        <p class="text-sm text-[#172E24]/75 dark:text-white/75 mt-1">
            Introduce el código público del torneo y la clave privada de recuperación (<code class="font-mono">J40R-...</code>) que recibiste al crearlo. Si iniciaste sesión, el torneo quedará vinculado permanentemente a tu cuenta.
        </p>
    </div>

    <form method="POST" action="{{ route('guest.recover.submit') }}" class="space-y-4">
        @csrf
        <div>
            <label for="access_code" class="block text-sm font-bold mb-1.5">Código del torneo</label>
            <input id="access_code" name="access_code" type="text" required value="{{ old('access_code') }}"
                   placeholder="J40-XXXXX"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 font-mono uppercase focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <div>
            <label for="recovery_token" class="block text-sm font-bold mb-1.5">Clave privada de recuperación</label>
            <input id="recovery_token" name="recovery_token" type="text" required value="{{ old('recovery_token') }}"
                   placeholder="J40R-..."
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 font-mono focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold text-base shadow-sm">
            Recuperar administración
        </button>
    </form>
</div>
@endsection
