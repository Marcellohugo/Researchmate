<x-layouts::app title="Bukti sumber">
    <div class="mx-auto max-w-4xl space-y-6">
        <x-research.project-nav :project="$project">
            <x-slot:action>
                @if($reviewUrl)
                    <a href="{{ $reviewUrl }}" class="rm-secondary-link" wire:navigate><flux:icon.arrow-left class="size-4" /> Kembali ke kutipan draf</a>
                @elseif($chunk->document->paper_id)
                    <a href="{{ route('projects.literature.show', [$project, $chunk->document->paper_id]) }}" class="rm-text-link" wire:navigate><flux:icon.arrow-left class="size-4" /> Kembali ke artikel</a>
                @endif
            </x-slot:action>
        </x-research.project-nav>
        <section class="rm-panel" aria-labelledby="source-text-heading">
            <header class="flex flex-wrap items-center justify-between gap-4 border-b border-line p-5 sm:p-6">
                <div class="min-w-0">
                    <h2 id="source-text-heading" class="rm-section-title">Potongan teks sumber</h2>
                    <p class="mt-1 break-words text-sm text-muted">{{ $chunk->document->original_filename }} · potongan #{{ $chunk->id }} @if($chunk->page_number)· halaman {{ $chunk->page_number }}@endif</p>
                </div>
                <a href="{{ route('projects.documents.show', [$project, $chunk->document]) }}{{ $chunk->page_number ? '#page='.$chunk->page_number : '' }}" class="rm-secondary-link">
                    <flux:icon.document-text class="size-4" /> Buka PDF asli
                </a>
            </header>
            <div class="p-5 sm:p-8">
                <blockquote class="rm-reading-text whitespace-pre-wrap break-words border-l-2 border-accent pl-4 text-base leading-8 sm:pl-6">{{ $chunk->content }}</blockquote>
            </div>
        </section>
    </div>
</x-layouts::app>
