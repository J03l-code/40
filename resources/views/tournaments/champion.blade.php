@extends('layouts.app')

@section('title', "Campeón · {$tournament->name} · J40")

@section('content')
<div class="max-w-4xl mx-auto space-y-8">
    <x-tournament-nav :tournament="$tournament" :member="$member" active="champion" />

    <div class="felt-surface rounded-3xl p-8 sm:p-12 text-center text-[#F7F7F2] shadow-xl ring-2 ring-[#D4AF37]/60 space-y-5">
        <div class="mx-auto h-20 w-20 rounded-full bg-[#D4AF37]/20 border-2 border-[#D4AF37] flex items-center justify-center">
            <svg class="h-10 w-10 text-[#D4AF37]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M5 3h14v4a5 5 0 01-4 4.9V15h3v2H6v-2h3v-3.1A5 5 0 015 7V3zm2 2v2a3 3 0 006 0V5H7z"/>
            </svg>
        </div>

        <p class="text-xs font-extrabold uppercase tracking-[0.2em] text-[#D4AF37]">Campeón Oficial · {{ $tournament->name }}</p>
        <h1 class="text-3xl sm:text-5xl font-black">{{ $tournament->championTeam?->name ?? 'Por definir' }}</h1>
        @if($tournament->championTeam)
            <p class="text-lg text-[#F7F7F2]/85">{{ $tournament->championTeam->players->pluck('name')->join(' y ') }}</p>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 max-w-xl mx-auto pt-4">
            @if($tournament->runnerUpTeam)
                <div class="rounded-2xl bg-black/25 p-4 border border-white/10">
                    <p class="text-xs text-[#D4AF37] font-bold">Subcampeón</p>
                    <p class="font-extrabold text-base mt-1">{{ $tournament->runnerUpTeam->name }}</p>
                    <p class="text-xs opacity-75">{{ $tournament->runnerUpTeam->players->pluck('name')->join(' y ') }}</p>
                </div>
            @endif
            @if($tournament->thirdPlaceTeam)
                <div class="rounded-2xl bg-black/25 p-4 border border-white/10">
                    <p class="text-xs text-emerald-300 font-bold">Tercer Puesto</p>
                    <p class="font-extrabold text-base mt-1">{{ $tournament->thirdPlaceTeam->name }}</p>
                    <p class="text-xs opacity-75">{{ $tournament->thirdPlaceTeam->players->pluck('name')->join(' y ') }}</p>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap justify-center gap-3 pt-4">
            <a href="{{ route('exports.certificate', [$tournament, 'champion']) }}" class="px-5 py-3 rounded-xl bg-[#D4AF37] text-[#123B2B] font-extrabold text-sm">Certificado Campeón (PDF)</a>
            @if($tournament->runnerUpTeam)
                <a href="{{ route('exports.certificate', [$tournament, 'runner_up']) }}" class="px-5 py-3 rounded-xl bg-white/15 hover:bg-white/25 text-white font-bold text-sm">Certificado Subcampeón</a>
            @endif
            <a href="{{ route('exports.pdf', $tournament) }}" class="px-5 py-3 rounded-xl bg-white/15 text-white font-bold text-sm">Resumen PDF</a>
            @auth
                <form method="POST" action="{{ route('tournaments.duplicate', $tournament) }}">
                    @csrf
                    <button type="submit" class="px-5 py-3 rounded-xl border border-[#D4AF37] text-[#D4AF37] font-bold text-sm">Duplicar configuración</button>
                </form>
            @endauth
        </div>
    </div>
</div>
@endsection
