<x-layouts::app title="Proyek baru">
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <a href="{{ route('dashboard') }}" class="rm-text-link" wire:navigate><flux:icon.arrow-left class="size-4" /> Kembali ke dasbor</a>
            <h1 class="rm-page-title mt-3">Buat proyek riset</h1>
            <p class="rm-page-description">Mulai dari topik dan pertanyaan penelitian. Kolom bertanda * wajib diisi.</p>
        </div>
        <x-research.notice />
        @include('projects.form')
    </div>
</x-layouts::app>
