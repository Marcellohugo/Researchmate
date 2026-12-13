<x-layouts::app title="Cari OpenAlex">
    @php($targetProject = $targetProject?->id)
    <div class="space-y-6" x-data="{ projectId: @js((string) ($targetProject ?? '')), pdfPreview: null, previewTitle: '' }">
        <div>
            @if($selectedProject)
                <a href="{{ route('projects.show', $selectedProject) }}#project-literature" class="rm-text-link mb-2" wire:navigate><flux:icon.arrow-left class="size-4" /> Koleksi {{ $selectedProject->title }}</a>
            @endif
            <h1 class="rm-page-title">Cari OpenAlex</h1><p class="rm-page-description">Cari artikel ilmiah dengan PDF akses terbuka.</p>
        </div>
        <x-research.notice />
        <form action="{{ route('openalex.index') }}" method="GET" class="rm-panel space-y-4 p-5" role="search" aria-label="Pencarian OpenAlex"
            x-data="{ searching: false }" x-on:submit="searching = true" x-on:pageshow.window="searching = false">
            <label for="openalex-search" class="rm-label">Topik atau kata kunci penelitian</label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <input id="openalex-search" type="search" name="query" class="rm-input min-w-0 sm:flex-1" value="{{ request('query') }}" placeholder="Contoh: generative AI critical thinking" minlength="2" maxlength="500" required>
                <button class="rm-primary-link" x-bind:disabled="searching"><flux:icon.magnifying-glass class="size-4" />
                    <span aria-live="polite" x-text="searching ? 'Mencari artikel…' : 'Cari artikel'">Cari artikel</span>
                </button>
            </div>
            <input type="hidden" name="project" x-bind:value="projectId" value="{{ $targetProject }}">
            <div class="grid max-w-md grid-cols-2 gap-3">
                <div><label for="oa-year-from" class="mb-1 block text-xs text-muted">Tahun mulai</label><input id="oa-year-from" type="number" name="year_from" class="rm-input" min="1500" max="{{ now()->year + 1 }}" placeholder="Semua tahun" value="{{ request('year_from', $selectedProject?->year_from) }}"></div>
                <div><label for="oa-year-to" class="mb-1 block text-xs text-muted">Tahun akhir</label><input id="oa-year-to" type="number" name="year_to" class="rm-input" min="1500" max="{{ now()->year + 1 }}" placeholder="Semua tahun" value="{{ request('year_to', $selectedProject?->year_to) }}"></div>
            </div>
            <p class="text-sm leading-6 text-muted">Baca PDF terlebih dahulu. Artikel tersimpan di proyek saat Anda memilih <strong>Tambahkan ke koleksi</strong>.</p>
        </form>
        @if($searchError)<p role="alert" class="rm-panel p-5 text-sm text-danger">{{ $searchError }}</p>@endif
        @if(request()->filled('query') && !$searchError)
            <section class="rm-panel" aria-labelledby="openalex-results">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line p-5">
                    <h2 id="openalex-results" class="rm-section-title">Hasil pencarian <span class="rm-count">{{ count($records) }} artikel</span></h2>
                    @if($projects->isNotEmpty())
                        <div class="w-full max-w-sm"><label for="openalex-project" class="mb-1 block text-xs text-muted">Tambahkan ke proyek</label><select id="openalex-project" class="rm-input" x-model="projectId"><option value="">Pilih proyek penelitian</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected($targetProject === $project->id)>{{ $project->title }}</option>@endforeach</select></div>
                    @else
                        <a href="{{ route('projects.create') }}" class="rm-secondary-link" wire:navigate>Buat proyek riset</a>
                    @endif
                </div>
                <div class="divide-y divide-line">
                    @forelse($records as $index => $record)
                        @php($match = $matches[$index] ?? null)
                        <article class="space-y-3 p-5 sm:p-6">
                            <div class="break-words"><h3 class="text-base font-semibold leading-6">{{ $record['title'] }}</h3><p class="mt-1 text-sm leading-5 text-muted">{{ implode(', ', $record['authors']) ?: 'Penulis belum tersedia' }} · {{ $record['publication_year'] ?? 'Tahun belum tersedia' }}</p>@if($record['journal_name'])<p class="mt-1 text-xs text-muted">{{ $record['journal_name'] }}</p>@endif</div>
                            <div class="flex flex-wrap gap-2">
                                <flux:modal.trigger name="openalex-pdf-preview"><button type="button" class="rm-secondary-link text-xs" x-on:click="pdfPreview = @js($record['pdf_url']); previewTitle = @js($record['title'])"><flux:icon.document-text class="size-4" /> Baca PDF</button></flux:modal.trigger>
                                @if($record['source_url'])<a href="{{ $record['source_url'] }}" class="rm-secondary-link text-xs" target="_blank" rel="noopener noreferrer">Halaman artikel ↗</a>@endif
                                @if($projects->isNotEmpty())
                                    @if($match)
                                        <a class="rm-text-link text-xs" wire:navigate x-show="projectId === '{{ $targetProject }}'"
                                            href="{{ route('projects.literature.show', [$targetProject, $match['paper']]) }}">
                                            {{ $match['field'] === 'title' ? 'Periksa artikel berjudul sama' : 'Sudah di koleksi · Lihat artikel' }}
                                        </a>
                                    @endif
                                    <form method="POST" action="{{ route('openalex.store') }}" class="flex flex-wrap items-center gap-3"
                                        @if($match && $match['field'] !== 'title') x-cloak x-show="projectId !== '{{ $targetProject }}'" @endif>
                                        @csrf
                                        <input type="hidden" name="work_id" value="{{ basename($record['openalex_id']) }}">
                                        <input type="hidden" name="project_id" x-bind:value="projectId" value="{{ $targetProject }}">
                                        @if($match && $match['field'] === 'title')
                                            <label class="flex items-center gap-2 text-xs" x-show="projectId === '{{ $targetProject }}'">
                                                <input type="checkbox" name="allow_same_title" value="1" required x-bind:disabled="projectId !== '{{ $targetProject }}'">
                                                Ini artikel yang berbeda
                                            </label>
                                        @endif
                                        <button class="rm-primary-link text-xs disabled:opacity-50" x-bind:disabled="!projectId" @disabled(!$targetProject)><flux:icon.plus class="size-4" /> Tambahkan ke koleksi</button>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="p-8 text-center"><h3 class="text-sm font-semibold">Belum ada jurnal dengan tautan PDF terbuka yang sesuai.</h3><p class="mt-2 text-sm text-muted">Coba kata kunci lebih luas atau ubah rentang tahun.</p></div>
                    @endforelse
                </div>
            </section>
        @endif
        <flux:modal name="openalex-pdf-preview" x-data x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'oa-preview-heading')" focusable class="w-full max-w-5xl p-0!">
            <div class="border-b border-line p-5 pr-14"><h2 id="oa-preview-heading" class="text-base font-semibold">Pratinjau PDF</h2><p class="mt-1 text-xs text-muted" x-text="previewTitle"></p></div>
            <template x-if="pdfPreview"><iframe x-bind:src="pdfPreview" x-bind:title="'PDF: ' + previewTitle" referrerpolicy="no-referrer" class="h-[65dvh] min-h-80 w-full border-0"></iframe></template>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line p-5"><p class="text-xs text-muted">Jika penerbit membatasi pratinjau, buka PDF di tab baru.</p><a x-bind:href="pdfPreview" target="_blank" rel="noopener noreferrer" class="rm-secondary-link">Buka PDF ↗</a></div>
        </flux:modal>
    </div>
</x-layouts::app>
