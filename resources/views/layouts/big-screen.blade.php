<!DOCTYPE html>
<html lang="es" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Pantalla Gigante · J40')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#08150F] text-[#F7F7F2] antialiased overflow-x-hidden">
    @yield('content')
    @stack('scripts')
</body>
</html>
