{{-- Kerangka autentikasi ringkas dengan logo, slot formulir, dan pemuatan skrip Flux. --}}<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        {{-- Gunakan partial bersama agar struktur dan label antarhalaman tetap konsisten. --}}@include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas antialiased">
        <main class="flex min-h-svh flex-col items-center justify-center px-4 py-8">
            <div class="flex w-full max-w-md flex-col items-center gap-6">
                <x-app-logo href="{{ route('home') }}" wire:navigate />
                <div class="rm-panel w-full p-5 sm:p-8">
                    {{ $slot }}
                </div>
            </div>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        {{-- Muat runtime interaksi komponen Flux setelah konten halaman. --}}@fluxScripts
    </body>
</html>
