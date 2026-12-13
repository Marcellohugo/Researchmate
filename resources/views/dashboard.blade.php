{{-- Dasbor menampilkan pencarian proyek pengguna. --}}
<x-layouts::app title="Dasbor">
    <div class="space-y-6">
        <div class="rm-page-header rm-masthead">
            <div class="min-w-0">
                <h1 class="rm-page-title">Dasbor riset</h1>
                <p class="rm-page-description">Buka proyek untuk melanjutkan penelitian Anda.</p>
            </div>
            <a href="{{ route('projects.create') }}" class="rm-primary-link" wire:navigate>
                <flux:icon.plus class="size-4" /> Proyek baru
            </a>
        </div>

        <x-research.notice />

        <x-research.panel title="Proyek riset">
            <x-slot:action><span class="text-sm text-muted">{{ $projects->total() }} proyek{{ request()->filled('search') ? ' ditemukan' : '' }}</span></x-slot:action>
            <form action="{{ route('dashboard') }}" method="GET" class="flex flex-wrap items-center gap-2 border-b border-line p-5" role="search" aria-label="Pencarian proyek">
                <input type="search" name="search" aria-label="Cari proyek" placeholder="Cari judul atau pertanyaan riset…" maxlength="200" value="{{ request('search') }}" class="rm-input min-w-0 flex-1">
                <button class="rm-secondary-link">Cari</button>
                @if(request()->filled('search'))<a href="{{ route('dashboard') }}" class="px-2 py-2 text-sm text-muted hover:text-ink" wire:navigate>Hapus pencarian</a>@endif
            </form>
            <div class="divide-y divide-line">
                @forelse ($projects as $project)
                    <article class="flex flex-wrap items-center gap-x-5 gap-y-2 px-5 py-5 sm:px-6">
                    <a href="{{ route('projects.show', $project) }}" class="group flex min-w-0 flex-[1_1_28rem] items-start gap-4 rounded-lg" wire:navigate>
                        <span class="rm-icon-box hidden sm:flex"><flux:icon.folder class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <h3 class="break-words text-base font-semibold group-hover:text-accent-content">{{ $project->title }}</h3>
                            <p class="mt-1 line-clamp-2 break-words text-sm leading-6 text-muted">{{ $project->research_question }}</p>
                            <p class="mt-2 text-xs text-muted">{{ $project->papers_count }} artikel · {{ $project->documents_count }} PDF · {{ $project->updated_at->diffForHumans() }}</p>
                        </div>
                        <flux:icon.chevron-right class="size-4 shrink-0 text-muted" />
                    </a>
                    @if($project->latest_review_id)
                        <a href="{{ route('projects.reviews.show', [$project, $project->latest_review_id]) }}" class="rm-secondary-link text-xs" aria-label="Baca draf: {{ $project->title }}" wire:navigate><flux:icon.document-text class="size-4" /> Baca draf</a>
                    @endif
                    </article>
                @empty
                    <div class="px-6 py-10 text-center">
                        <h3 class="text-sm font-semibold">{{ request()->filled('search') ? 'Belum ada proyek yang sesuai' : 'Mulai penelitian pertama Anda' }}</h3>
                        <p class="mx-auto mt-2 max-w-sm text-sm leading-6 text-muted">{{ request()->filled('search') ? 'Coba kata kunci lain atau hapus pencarian.' : 'Buat proyek untuk mengumpulkan literatur dan menelusuri bukti penelitian.' }}</p>
                        @unless(request()->filled('search'))<a href="{{ route('projects.create') }}" class="rm-secondary-link mt-5" wire:navigate>Buat proyek pertama</a>@endunless
                    </div>
                @endforelse
            </div>
            @if($projects->hasPages())<div class="border-t border-line p-5">{{ $projects->links() }}</div>@endif
        </x-research.panel>
    </div>
</x-layouts::app>
