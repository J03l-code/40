@extends('layouts.app')

@section('title', 'Crear cuenta · B40')

@section('content')
<div class="max-w-md mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-8 shadow-sm space-y-6">
    <div>
        <h1 class="text-2xl font-extrabold">Crear cuenta en B40</h1>
        <p class="text-sm text-[#172E24]/75 dark:text-white/75 mt-1">Guarda tu historial, organiza torneos ilimitados y retoma desde cualquier lugar.</p>
    </div>

    <form method="POST" action="{{ route('register.submit') }}" class="space-y-4">
        @csrf
        <div>
            <label for="name" class="block text-sm font-bold mb-1">Nombre o apodo</label>
            <input id="name" name="name" type="text" required autocomplete="name" value="{{ old('name') }}"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <div>
            <label for="email" class="block text-sm font-bold mb-1">Correo electrónico</label>
            <input id="email" name="email" type="email" required autocomplete="email" value="{{ old('email') }}"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <div>
            <label for="password" class="block text-sm font-bold mb-1">Contraseña (mín. 8 caracteres, letras y números)</label>
            <input id="password" name="password" type="password" required autocomplete="new-password"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <div>
            <label for="password_confirmation" class="block text-sm font-bold mb-1">Confirmar contraseña</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                   class="w-full rounded-xl border border-[#123B2B]/25 dark:border-white/20 bg-[#F7F7F2] dark:bg-[#0B1B14] px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-[#16583D]">
        </div>

        <label class="flex items-start gap-2.5 text-sm cursor-pointer">
            <input type="checkbox" name="terms" value="1" required class="mt-1 rounded border-[#123B2B]/30 text-[#16583D] focus:ring-[#16583D]">
            <span>Acepto los <a href="{{ route('terms') }}" class="underline font-semibold">Términos de Uso</a> y la <a href="{{ route('privacy') }}" class="underline font-semibold">Política de Privacidad</a>.</span>
        </label>

        <button type="submit" class="w-full py-3.5 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-white font-bold text-base shadow-sm">
            Crear cuenta
        </button>
    </form>

    <p class="text-sm text-center text-[#172E24]/75 dark:text-white/75">
        ¿Ya tienes cuenta?
        <a href="{{ route('login') }}" class="font-bold text-[#16583D] dark:text-[#D4AF37] hover:underline">Inicia sesión</a>
    </p>
</div>
@endsection
