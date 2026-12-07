@extends('layouts.app')

@section('title', 'Sin conexión · B40')

@section('content')
<div class="max-w-md mx-auto text-center rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-8 space-y-4">
    <h1 class="text-2xl font-extrabold">Sin conexión a internet</h1>
    <p class="text-sm text-[#172E24]/75 dark:text-white/75">
        No pudimos conectar con el servidor de B40. Si estabas anotando en una mesa, tus operaciones pendientes permanecen seguras en el almacenamiento local auxiliar de tu dispositivo hasta que regrese la señal.
    </p>
    <button type="button" onclick="window.location.reload()" class="px-5 py-3 rounded-xl bg-[#16583D] text-white font-bold text-sm">
        Reintentar conexión
    </button>
</div>
@endsection
