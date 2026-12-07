@extends('layouts.app')

@section('title', 'Iniciar sesión · B40')

@section('content')
<div class="max-w-md mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold">Iniciar sesión en B40</h1>
        <p class="text-sm text-[#172E24]/75 dark:text-white/75 mt-1">Administra tus campeonatos desde cualquier dispositivo.</p>
    </div>

    <form method="POST" action="{{ route('login.submit') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-sm font-bold mb-1">Correo electrónico</label>
            <input id="email" name="email" type="email" required autocomplete="email" value="{{ old('email') }}"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <div>
            <label for="password" class="block text-sm font-bold mb-1">Contraseña</label>
            <input id="password" name="password" type="password" required autocomplete="current-password"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <div class="flex items-center justify-between text-sm">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="remember" class="rounded border-[#123B2B]/30 text-[#16583D] focus:ring-[#16583D]">
                <span>Mantener sesión</span>
            </label>
            <a href="{{ route('password.request') }}" class="font-semibold text-[#16583D] dark:text-[#D4AF37] hover:underline">¿Olvidaste tu contraseña?</a>
        </div>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold text-base shadow-sm">
            Entrar a mi panel
        </button>
    </form>

    <p class="text-sm text-center text-[#172E24]/75 dark:text-white/75">
        ¿Aún no tienes cuenta?
        <a href="{{ route('register') }}" class="font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">Regístrate gratis</a>
    </p>
</div>
@endsection
