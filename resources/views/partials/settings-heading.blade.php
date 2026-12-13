<header class="mb-6">
    <a href="{{ route('dashboard') }}" class="rm-text-link mb-3" wire:navigate>
        <flux:icon.arrow-left class="size-4" /> Kembali ke dasbor
    </a>
    <h1 class="rm-page-title">{{ $title ?? 'Pengaturan akun' }}</h1>
</header>
