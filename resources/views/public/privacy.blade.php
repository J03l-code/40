@extends('layouts.app')

@section('title', 'Política de Privacidad · J40')

@section('content')
<div class="max-w-4xl mx-auto rounded-3xl border border-[#123B2B]/15 dark:border-white/10 bg-white dark:bg-[#10241B] p-6 sm:p-10 space-y-5 text-sm leading-relaxed">
    <h1 class="text-3xl font-extrabold">Política de Privacidad de J40</h1>
    <p class="text-xs text-[#172E24]/65 dark:text-white/60">Borrador preparado para revisión conforme a la Ley Orgánica de Protección de Datos Personales (LOPDP) de Ecuador.</p>

    <h2 class="text-lg font-bold pt-2">1. Minimización de datos</h2>
    <p>J40 solicita exclusivamente los datos indispensables para organizar campeonatos: nombre o apodo de los participantes, correo electrónico del organizador para autenticación y recuperación de cuenta, y registros técnicos de seguridad de sesión. No solicitamos número de cédula, dirección domiciliaria, fecha de nacimiento ni número telefónico.</p>

    <h2 class="text-lg font-bold pt-2">2. Privacidad de jugadores y visibilidad</h2>
    <p>Los correos electrónicos de los usuarios nunca se exponen en tablas públicas de resultados, llaves o pantallas gigantes. Los jugadores inscritos por un organizador pueden participar utilizando nombres o apodos, y el organizador puede configurar cada torneo como Público, Solo con enlace o Privado.</p>

    <h2 class="text-lg font-bold pt-2">3. Derechos del titular</h2>
    <p>Todo usuario registrado puede modificar su perfil, descargar sus datos en formato JSON desde su panel de perfil, revocar sesiones activas o eliminar su cuenta de forma permanente y segura.</p>
</div>
@endsection
