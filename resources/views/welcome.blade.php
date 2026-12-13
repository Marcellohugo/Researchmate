<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>@include('partials.head', ['title' => 'Selamat datang'])</head>
    <body class="min-h-screen bg-canvas antialiased">
        <div class="mx-auto max-w-6xl px-4 sm:px-8">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line py-4">
                <x-app-logo href="{{ route('home') }}" wire:navigate />
                <nav aria-label="Akses akun">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rm-secondary-link" wire:navigate>Dasbor</a>
                    @else
                        <a href="{{ route('login') }}" class="rm-secondary-link" wire:navigate>Masuk</a>
                    @endauth
                </nav>
            </header>
            <main id="main-content" class="space-y-5 py-6 sm:py-10">
                <section class="rm-masthead px-6! py-10! sm:px-12! sm:py-16!" aria-labelledby="welcome-title">
                    <h1 id="welcome-title" class="rm-page-title max-w-[20ch] text-[clamp(2.5rem,6vw,4.5rem)]!">Ruang kerja untuk penelitian literatur Anda.</h1>
                    <p class="rm-page-description mt-5! max-w-xl! text-base!">Kumpulkan artikel, bandingkan temuan, dan telusuri kutipan hingga ke halaman PDF sumbernya.</p>
                    @auth
                        <a href="{{ route('dashboard') }}" class="rm-primary-link mt-7" wire:navigate>Buka dasbor <flux:icon.arrow-right class="size-4" /></a>
                    @else
                        @if(Route::has('register'))
                            <a href="{{ route('register') }}" class="rm-primary-link mt-7" wire:navigate>Buat akun penelitian <flux:icon.arrow-right class="size-4" /></a>
                        @endif
                    @endauth
                </section>
                <div class="grid gap-4 sm:grid-cols-2">
                    <a href="{{ route('openalex.index') }}" class="rm-panel group flex items-start gap-4 p-5 hover:border-accent sm:p-6" wire:navigate>
                        <span class="rm-icon-box"><flux:icon.magnifying-glass class="size-5" /></span>
                        <div class="flex-1"><h2 class="rm-section-title group-hover:text-accent-content">Cari artikel di OpenAlex</h2>
                            <p class="mt-1 text-sm leading-6 text-muted">Pratinjau PDF sebelum memasukkannya ke koleksi.</p></div>
                        <flux:icon.arrow-right class="mt-1 size-4 shrink-0 text-muted" />
                    </a>
                    <a href="{{ route('projects.create') }}" class="rm-panel group flex items-start gap-4 p-5 hover:border-accent sm:p-6" wire:navigate>
                        <span class="rm-icon-box"><flux:icon.folder class="size-5" /></span>
                        <div class="flex-1"><h2 class="rm-section-title group-hover:text-accent-content">Buat proyek riset</h2>
                            <p class="mt-1 text-sm leading-6 text-muted">Mulai dari pertanyaan penelitian dan PDF yang Anda miliki.</p></div>
                        <flux:icon.arrow-right class="mt-1 size-4 shrink-0 text-muted" />
                    </a>
                </div>
            </main>
        </div>
        @fluxScripts
    </body>
</html>
