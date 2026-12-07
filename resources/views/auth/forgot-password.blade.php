@extends('layouts.app')

@section('title', 'Recuperar contraseña · J40')

@section('content')
<div class="max-w-md mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold">Recuperar contraseña</h1>
        <p class="text-sm text-[#172E24]/75 dark:text-white/75 mt-1">Te enviaremos un enlace seguro para restablecer tu acceso.</p>
    </div>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-sm font-bold mb-1">Correo electrónico</label>
            <input id="email" name="email" type="email" required value="{{ old('email') }}"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3">
        </div>
        <button type="submit" class="w-full py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold">
            Enviar enlace de recuperación
        </button>
    </form>
</div>
@endsection
