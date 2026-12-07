@extends('layouts.app')

@section('title', 'Mantenimiento programado · J40')

@section('content')
<div class="max-w-lg mx-auto rounded-3xl border border-[#D4AF37]/50 bg-[#123B2B] text-[#F7F7F2] p-8 text-center space-y-4">
    <h1 class="text-2xl font-extrabold text-[#D4AF37]">Mantenimiento programado</h1>
    <p class="text-sm text-[#F7F7F2]/85">{{ $message }}</p>
</div>
@endsection
