<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#123B2B">
    <title>@yield('title', b40_setting('brand_name', config('b40.brand.name', 'B40')).' — Torneos de Cuarenta Ecuatoriano')</title>
    <meta name="description" content="@yield('meta_description', 'Organiza campeonatos profesionales de Cuarenta ecuatoriano: llaves exactas, marcador digital en vivo, reglamento configurable y modo pantalla gigante.')">
    <meta name="keywords" content="organizar torneo de 40, torneos de cuarenta ecuador, campeonato de 40, llaves para torneos de 40, marcador de cuarenta, organizador de campeonatos, torneos de cartas ecuatorianos">
    <link rel="manifest" href="{{ route('pwa.manifest') }}">
    <link rel="icon" type="image/svg+xml" href="/icons/b40-icon-192.svg">
    <link rel="apple-touch-icon" href="/icons/b40-icon-192.svg">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        (function(){
            var m = localStorage.getItem('b40_theme') || 'system';
            var d = m === 'dark' || (m === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (d) document.documentElement.classList.add('dark');
        })();
    </script>
</head>
<body class="min-h-screen flex flex-col antialiased bg-[#F7F7F2] text-[#172E24] dark:bg-[#0B1B14] dark:text-[#F3F4EF]"
      x-data="{ mobileMenu: false, online: navigator.onLine }"
      @online.window="online = true"
      @offline.window="online = false">

    <a href="#contenido-principal" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 bg-[#16583D] text-white px-4 py-2 rounded-lg z-50">
        Ir al contenido principal
    </a>

    <!-- Offline connectivity banner -->
    <div x-show="!online" x-cloak class="bg-[#B91C1C] text-white text-xs sm:text-sm font-semibold text-center py-1.5 px-4 no-print">
        Sin conexión a internet. Las anotaciones pendientes se guardarán localmente hasta recuperar señal.
    </div>

    <header class="sticky top-0 z-40 border-b border-[#123B2B]/15 dark:border-white/10 bg-[#F7F7F2]/95 dark:bg-[#0B1B14]/95 backdrop-blur no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="focus:outline-none focus:ring-2 focus:ring-[#16583D] rounded-lg">
                <x-b40-logo size="md" />
            </a>

            <nav class="hidden md:flex items-center gap-6 text-sm font-semibold" aria-label="Navegación principal">
                <a href="{{ route('home') }}#como-funciona" class="hover:text-[#16583D] dark:hover:text-[#D4AF37]">Cómo funciona</a>
                <a href="{{ route('rules.guide') }}" class="hover:text-[#16583D] dark:hover:text-[#D4AF37]">Reglamento 40</a>
                <a href="{{ route('join.form') }}" class="hover:text-[#16583D] dark:hover:text-[#D4AF37]">Unirse</a>
                @auth
                    <a href="{{ route('dashboard') }}" class="hover:text-[#16583D] dark:hover:text-[#D4AF37]">Mi Panel</a>
                    @if(auth()->user()->is_superadmin)
                        <a href="{{ route('admin.index') }}" class="text-[#D4AF37] hover:underline">Superadmin</a>
                    @endif
                @endauth
            </nav>

            <div class="hidden md:flex items-center gap-2.5">
                <button type="button" onclick="window.b40Theme.toggle()" aria-label="Cambiar modo oscuro"
                        class="p-2 rounded-lg border border-[#123B2B]/20 dark:border-white/15 hover:bg-[#16583D]/10 text-sm">
                    <span class="dark:hidden">Oscuro</span>
                    <span class="hidden dark:inline">Claro</span>
                </button>

                @auth
                    <a href="{{ route('tournaments.create') }}" class="px-4 py-2 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-[#F7F7F2] text-sm font-bold shadow-sm transition-colors">
                        + Crear Torneo
                    </a>
                    <a href="{{ route('profile.edit') }}" class="px-3 py-2 rounded-xl border border-[#123B2B]/20 dark:border-white/15 text-sm font-semibold hover:bg-[#16583D]/10">
                        {{ Str::limit(auth()->user()->name, 16) }}
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="px-3 py-2 rounded-xl text-sm font-semibold text-[#B91C1C] dark:text-red-300 hover:bg-[#B91C1C]/10">
                            Salir
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="px-3.5 py-2 rounded-xl border border-[#123B2B]/25 dark:border-white/20 text-sm font-semibold hover:bg-[#16583D]/10">
                        Iniciar sesión
                    </a>
                    <a href="{{ route('register') }}" class="px-3.5 py-2 rounded-xl border border-[#16583D] text-[#16583D] dark:text-[#D4AF37] dark:border-[#D4AF37] text-sm font-bold hover:bg-[#16583D]/10">
                        Registrarse
                    </a>
                    <a href="{{ route('tournaments.create') }}" class="px-4 py-2 rounded-xl bg-[#16583D] hover:bg-[#123B2B] text-[#F7F7F2] text-sm font-bold shadow-sm">
                        Crear Torneo
                    </a>
                @endauth
            </div>

            <div class="flex md:hidden items-center gap-2">
                <button type="button" onclick="window.b40Theme.toggle()" aria-label="Cambiar tema" class="p-2 rounded-lg border border-[#123B2B]/20 dark:border-white/15 text-xs font-semibold">
                    Tema
                </button>
                <button type="button" @click="mobileMenu = !mobileMenu" aria-label="Abrir menú" class="p-2.5 rounded-xl bg-[#16583D] text-white font-bold text-sm">
                    Menú
                </button>
            </div>
        </div>

        <!-- Mobile Menu -->
        <div x-show="mobileMenu" x-cloak class="md:hidden border-t border-[#123B2B]/15 dark:border-white/10 px-4 py-4 space-y-2 bg-[#F7F7F2] dark:bg-[#0B1B14]">
            <a href="{{ route('tournaments.create') }}" class="block w-full text-center py-3 rounded-xl bg-[#16583D] text-white font-bold">+ Crear Torneo</a>
            <a href="{{ route('join.form') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Unirse con código</a>
            <a href="{{ route('rules.guide') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Reglamento del Cuarenta</a>
            @auth
                <a href="{{ route('dashboard') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Mi Panel de Torneos</a>
                <a href="{{ route('profile.edit') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Mi Perfil</a>
                @if(auth()->user()->is_superadmin)
                    <a href="{{ route('admin.index') }}" class="block py-2.5 px-3 rounded-lg font-semibold text-[#D4AF37]">Superadministración</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full text-left py-2.5 px-3 rounded-lg font-semibold text-[#B91C1C]">Cerrar sesión</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Iniciar sesión</a>
                <a href="{{ route('register') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Registrarse</a>
                <a href="{{ route('guest.recover.form') }}" class="block py-2.5 px-3 rounded-lg font-semibold hover:bg-[#16583D]/10">Recuperar torneo rápido</a>
            @endauth
        </div>
    </header>

    <main id="contenido-principal" class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
        @include('components.flash-messages')
        @yield('content')
    </main>

    <footer class="border-t border-[#123B2B]/15 dark:border-white/10 bg-[#123B2B] text-[#F7F7F2] py-10 mt-12 no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 md:grid-cols-4 gap-8 text-sm">
            <div class="md:col-span-2 space-y-2">
                <p class="text-lg font-extrabold tracking-tight text-[#D4AF37]">{{ b40_setting('brand_name', 'B40') }}</p>
                <p class="text-[#F7F7F2]/85">{{ b40_setting('brand_slogan', config('b40.brand.slogan')) }}</p>
                <p class="text-xs text-[#F7F7F2]/65">Plataforma digital para la organización formal de campeonatos presenciales del Cuarenta ecuatoriano. Sin apuestas ni dinero real.</p>
            </div>
            <div class="space-y-2">
                <p class="font-bold text-[#D4AF37]">Plataforma</p>
                <ul class="space-y-1.5 text-[#F7F7F2]/80">
                    <li><a href="{{ route('tournaments.create') }}" class="hover:underline">Crear campeonato</a></li>
                    <li><a href="{{ route('join.form') }}" class="hover:underline">Unirse a un torneo</a></li>
                    <li><a href="{{ route('guest.recover.form') }}" class="hover:underline">Recuperar torneo rápido</a></li>
                    <li><a href="{{ route('rules.guide') }}" class="hover:underline">Reglamento del Cuarenta</a></li>
                </ul>
            </div>
            <div class="space-y-2">
                <p class="font-bold text-[#D4AF37]">Legal y Ayuda</p>
                <ul class="space-y-1.5 text-[#F7F7F2]/80">
                    <li><a href="{{ route('privacy') }}" class="hover:underline">Política de Privacidad</a></li>
                    <li><a href="{{ route('terms') }}" class="hover:underline">Términos de Uso</a></li>
                    <li><a href="{{ route('home') }}#faq" class="hover:underline">Preguntas Frecuentes</a></li>
                </ul>
            </div>
        </div>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-8 pt-6 border-t border-white/10 flex flex-col sm:flex-row items-center justify-between text-xs text-[#F7F7F2]/65 gap-2">
            <span>&copy; {{ date('Y') }} B40 · Ecuador · Horario oficial America/Guayaquil</span>
            <span>PWA instalable · Sincronización en vivo</span>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
