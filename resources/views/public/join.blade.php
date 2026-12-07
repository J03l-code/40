@extends('layouts.app')

@section('title', 'Unirse a un torneo · J40')

@section('content')
<div class="max-w-lg mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold">Unirse a un campeonato</h1>
        <p class="text-sm text-[#172E24]/75 dark:text-white/75 mt-1">
            Ingresa el código del campeonato (ej. <code class="font-mono">J40-XXXXX</code>) para seguirlo en vivo, o un código de invitación (<code class="font-mono">INV-XXXXXX</code>) si recibiste rol de juez o coorganizador.
        </p>
    </div>

    <form method="POST" action="{{ route('join.submit') }}" class="space-y-4">
        @csrf
        <div>
            <label for="code" class="block text-sm font-bold mb-1.5">Código de acceso o invitación</label>
            <input id="code" name="code" type="text" required value="{{ old('code', $prefillCode) }}"
                   placeholder="J40-XXXXX o INV-XXXXXX"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 font-mono uppercase text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold text-base shadow-sm">
            Ingresar al torneo
        </button>
    </form>

    <div class="pt-4 border-t border-[#123B2B]/10 dark:border-white/10 text-sm flex justify-between">
        <a href="{{ route('guest.recover.form') }}" class="font-semibold text-[#16583D] dark:text-[#D4AF37] hover:underline">¿Creaste un torneo rápido y quieres recuperarlo?</a>
    </div>
</div>
@endsection
