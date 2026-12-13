<x-layouts::app :title="$paper->title">
    <div class="space-y-6">
        <x-research.project-nav :project="$project" section="Artikel" :show-heading="false" />
        <a href="{{ route('projects.show', $project) }}#source-paper-{{ $paper->id }}" class="rm-text-link" wire:navigate><flux:icon.arrow-left class="size-4" /> Kembali ke koleksi literatur</a>
        <section class="rm-panel p-5 sm:p-6" aria-labelledby="article-title">
            <h1 id="article-title" class="rm-page-title max-w-[36ch]">{{ $paper->title }}</h1>
            <p class="mt-2 text-sm leading-6 text-muted">{{ collect($paper->authors ?? [])->map(fn ($author) => is_array($author) ? ($author['name'] ?? $author['display_name'] ?? '') : $author)->implode(', ') ?: 'Penulis belum tersedia' }} · {{ $paper->publication_year ?? 'Tahun belum tersedia' }}</p>
            @if($paper->journal_name)<p class="mt-1 text-sm text-muted">{{ $paper->journal_name }}</p>@endif
            <div class="mt-4 flex flex-wrap gap-3">
                @if($sourceUrl)<a href="{{ $sourceUrl }}" target="_blank" rel="noopener noreferrer" class="rm-secondary-link"><flux:icon.arrow-top-right-on-square class="size-4" /> Baca publikasi asli</a>@endif
                @if($paper->doi && (!$sourceUrl || \App\Services\Academic\OpenAlexService::normalizeDoi(rawurldecode($sourceUrl)) !== \App\Services\Academic\OpenAlexService::normalizeDoi($paper->doi)))<a href="https://doi.org/{{ rawurlencode($paper->doi) }}" target="_blank" rel="noopener noreferrer" class="rm-secondary-link">Buka DOI</a>@endif
                @unless($collectionLocked)<a href="{{ route('projects.literature.edit', [$project, $paper]) }}" class="rm-secondary-link" wire:navigate><flux:icon.pencil class="size-4" /> Ubah metadata</a>@endunless
                @if(!$documentAvailable && !$collectionLocked && $project->research_mode === 'online' && $paper->openalex_id && (!$document || $document->extraction_status === 'failed'))
                    <form method="POST" action="{{ route('projects.literature.pdf', [$project, $paper]) }}">@csrf<button class="rm-primary-link"><flux:icon.arrow-down-tray class="size-4" /> {{ $document ? 'Coba ambil PDF lagi' : 'Ambil PDF lengkap' }}</button></form>
                @endif
            </div>
            <div class="mt-5 border-t border-line pt-4">@include('research.ai-paper-action', ['compact' => false, 'sourceDocument' => $document])</div>
            @if($analysis)
                <a href="#article-analysis" class="rm-text-link" x-data x-on:click="document.getElementById('article-analysis').open = true"><flux:icon.document-text class="size-4" /> Lihat hasil analisis</a>
            @endif
        </section>
        <details id="article-abstract" class="rm-disclosure">
            <summary>Abstrak</summary>
            <div class="border-t border-line p-5 sm:p-6"><p class="rm-reading-text whitespace-pre-line break-words text-base leading-7">{{ $paper->abstract ?: 'Abstrak belum tersedia dari sumber artikel.' }}</p></div>
        </details>
        @if($document)
            <section class="rm-panel overflow-hidden" aria-labelledby="pdf-heading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-5">
                    <div class="min-w-0"><h2 id="pdf-heading" class="rm-section-title">Dokumen PDF</h2><p class="mt-1 break-words text-sm text-muted">{{ $document->original_filename }} · {{ __('document.'.$document->extraction_status) }}</p></div>
                    @if($documentAvailable)<a href="{{ route('projects.documents.show', [$project, $document]) }}" target="_blank" rel="noopener noreferrer" class="rm-secondary-link">Buka PDF ↗</a>@endif
                </div>
                @if($documentAvailable)
                    <iframe src="{{ route('projects.documents.show', [$project, $document]) }}" title="PDF: {{ $paper->title }}" class="h-[72dvh] min-h-96 w-full border-0"></iframe>
                @else
                    <p role="status" class="p-5 text-sm leading-6 text-muted">{{ $document->extraction_status === 'failed' ? 'PDF belum berhasil diambil. Coba ambil ulang atau unggah salinan lengkap yang dapat Anda akses.' : 'PDF sedang diambil dan disiapkan. Tampilan akan diperbarui setelah proses selesai.' }}</p>
                @endif
                <div class="space-y-3 border-t border-line p-5">
                    @if($document->error_message)<p role="alert" class="text-xs text-danger">{{ $document->error_message }}</p>@endif
                    @unless($collectionLocked)
                        <details><summary class="cursor-pointer text-xs font-medium text-muted">Kelola PDF</summary>
                            <div class="mt-3 flex flex-wrap items-center gap-3">
                                @if($documentAvailable)<form method="POST" action="{{ route('projects.documents.reindex', [$project, $document]) }}">@csrf<button class="rm-secondary-link">Indeks ulang</button></form>@endif
                                <form method="POST" action="{{ route('projects.documents.destroy', [$project, $document]) }}" x-data x-on:submit="if (!window.confirm('Hapus PDF ini? Hasil yang memakai sumber ini akan ditandai untuk ditinjau ulang.')) $event.preventDefault()">@csrf @method('DELETE')<button class="rm-secondary-link text-danger!">Hapus PDF</button></form>
                            </div>
                        </details>
                    @endunless
                </div>
            </section>
        @else
            <p class="rounded-lg border border-line p-4 text-sm leading-6 text-muted">PDF belum tersedia dalam proyek ini. {{ $sourceUrl || $paper->doi ? 'Buka publikasi asli untuk membaca artikel lengkap sesuai akses yang tersedia.' : 'Metadata belum mencantumkan tautan publikasi asli.' }}</p>
        @endif
        @include('research.article-results', ['resultPrefix' => 'article', 'openAnalysis' => true])
        @include('research.ai-poll')
    </div>
</x-layouts::app>
