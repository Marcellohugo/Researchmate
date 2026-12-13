{{-- Kerangka aplikasi dengan navigasi riset dan menu akun. --}}<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        {{-- Gunakan partial bersama agar struktur dan label antarhalaman tetap konsisten. --}}@include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas antialiased">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-accent focus:p-3 focus:text-white">Lewati ke konten utama</a>

        @php
            $navigationProject = request()->route('project');
            $navigationLinks = [
                ['Dasbor', route('dashboard'), 'home', request()->routeIs('dashboard')],
                ['Cari OpenAlex', route('openalex.index', $navigationProject instanceof \App\Models\ResearchProject ? ['project' => $navigationProject->id] : []), 'magnifying-glass', request()->routeIs('openalex.*')],
            ];
        @endphp

        <flux:header class="rm-topbar">
            <x-app-logo href="{{ route('dashboard') }}" class="rm-topbar-logo shrink-0" aria-label="ResearchMate — Dasbor" wire:navigate />

            <nav class="rm-topbar-navigation" aria-label="Navigasi utama">
                @foreach($navigationLinks as [$label, $url, $icon, $current])
                    <a href="{{ $url }}" @if($current) aria-current="page" @endif aria-label="{{ $label }}" class="rm-topbar-link" wire:navigate><flux:icon :icon="$icon" class="size-4 shrink-0" /><span>{{ $label }}</span></a>
                @endforeach
            </nav>

            <div class="rm-topbar-account"
                x-data="{ account: @js(['name' => auth()->user()->name, 'email' => auth()->user()->email, 'initials' => auth()->user()->initials()]) }"
                x-on:account-profile-updated.window="account = $event.detail">
                <x-desktop-user-menu />
            </div>
        </flux:header>

        {{ $slot }}

        {{-- Toast dipertahankan saat wire:navigate mengganti halaman agar umpan balik tidak langsung hilang. --}}@persist('toast')
            <flux:toast.group><flux:toast /></flux:toast.group>
        @endpersist
        {{-- Muat runtime interaksi komponen Flux setelah konten halaman. --}}@fluxScripts
    </body>
</html>
