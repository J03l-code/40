@extends('layouts.app')

@section('title', 'Restablecer contraseña · B40')

@section('content')
<div class="max-w-md mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
    <h1 class="text-2xl font-extrabold">Nueva contraseña</h1>
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label for="email" class="block text-sm font-bold mb-1">Correo electrónico</label>
            <input id="email" name="email" type="email" required value="{{ old('email', $email) }}"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3">
        </div>
        <div>
            <label for="password" class="block text-sm font-bold mb-1">Nueva contraseña</label>
            <input id="password" name="password" type="password" required
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3">
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-bold mb-1">Confirmar contraseña</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3">
        </div>
        <button type="submit" class="w-full py-3.5 rounded-xl bg-[#16583D] text-white font-bold">
            Guardar nueva contraseña
        </button>
    </form>
</div>
@endsection
