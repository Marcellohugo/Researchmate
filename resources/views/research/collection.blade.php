@php
    $collectionLocked = $projectEditLocked;
    $readyAnalyses = $analysesByPaper->where('evidence_level', 'full_text')->sortBy('paper_id');
    $ready = $readyAnalyses->count();
    $review = $latestActions->get('reviewing');
    $reviewStale = $review && ($readyAnalyses->pluck('id')->all() !== data_get($review->workflow_state, 'input.analysis_ids') || $project->research_question !== data_get($review->workflow_state, 'project_snapshot.research_question'));
    $currentDraft = $review && !$reviewStale;
    $hasClaims = $currentDraft && ($reviewerCount || \App\Services\Reports\DraftEvidence::claims(data_get($review->workflow_state, 'reviewing', ['sections' => []])));
    $assessmentLabel = match ($reviewerCount) {
        0 => 'Nilai klaim',
        1 => 'Lanjutkan penilaian',
        default => 'Lihat evaluasi',
    };
    $batchRun = $actionRuns->first();
    $batch = data_get($batchRun?->workflow_state, 'analysis_batch');
    $batchActive = $batch && in_array($batchRun->status, ['analyzing', 'pending'], true);
    $blockedIds = $documents->whereIn('extraction_status', ['downloading', 'queued', 'processing', 'pending'])->pluck('paper_id')->all();
    $indexedIds = array_values(array_diff($fullTextPaperIds, $blockedIds));
    $reviewBlocked = (bool) array_intersect($readyAnalyses->keys()->all(), $blockedIds);
@endphp
<div class="space-y-5" x-data="{
    search: '', status: @js(request()->query('analysis') === 'pending' ? 'pending' : ''), selectedPapers: [],
    indexedIds: @js($indexedIds), limit: @js((int) config('ai.max_papers', 20)),
    get selectedPdfs() {
        return this.selectedPapers.filter(id => this.indexedIds.includes(Number(id)));
    },
    pendingPdfs() {
        return [...this.$root.querySelectorAll('[data-source-paper][data-analysis=pending]')]
            .filter(row => this.matches(row))
            .map(row => row.querySelector('input[type=checkbox]').value)
            .filter(id => this.indexedIds.includes(Number(id))).slice(0, this.limit);
    },
    matches(row) {
        return (!this.status || row.dataset.analysis === this.status) && row.dataset.sourceSearch.includes(this.search.trim().toLowerCase());
    },
    countMatches() {
        return [...this.$root.querySelectorAll('[data-source-paper]')].filter(row => this.matches(row)).length;
    }
}">
    <nav aria-label="Bagian proyek" class="rm-section-links">
        <a href="#project-ai"><flux:icon.clipboard-document-list class="size-4" /> Rencana</a>
        <a href="#project-literature"><flux:icon.book-open class="size-4" /> Koleksi</a>
        @if($ready >= 2)
            <a href="#project-matrix" x-on:click="document.getElementById('project-matrix').open = true"><flux:icon.table-cells class="size-4" /> Bandingkan</a>
        @endif
        <a href="#project-review"><flux:icon.document-text class="size-4" /> Tinjauan pustaka</a>
    </nav>
    @include('research.ai-actions')
    <section id="project-literature" class="rm-panel overflow-clip" aria-labelledby="literature-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-5">
            <div>
                <h2 id="literature-heading" class="rm-section-title">Koleksi literatur <span class="rm-count">{{ $papers->count() }} artikel</span></h2>
                @if($papers->isNotEmpty())
                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                        <span>{{ $ready }} dari {{ $papers->count() }} artikel siap dirangkum.</span>
                        @if($reviewBlocked)
                            <span>Menunggu pengindeksan PDF.</span>
                        @elseif($ready && !$aiBusy)
                            @if($currentDraft)
                                <a class="font-medium text-accent-content hover:underline" href="{{ route('projects.reviews.show', [$project, $review]) }}" wire:navigate>Buka draf</a>
                                @if($hasClaims)
                                    <a class="font-medium text-accent-content hover:underline" href="{{ route('projects.reviews.assessments', [$project, $review]) }}" wire:navigate>{{ $assessmentLabel }} · {{ $reviewerCount }}/2 penilai</a>
                                @endif
                            @else
                                <a href="#project-review" class="inline-flex items-center gap-1 font-medium text-accent-content hover:underline">
                                    {{ $reviewStale ? 'Draf perlu diperbarui' : 'Susun tinjauan pustaka' }} <flux:icon.arrow-down class="size-4" />
                                </a>
                            @endif
                        @endif
                    </div>
                @endif
            </div>
            <div class="rm-collection-tools flex flex-wrap items-center gap-2">
                @if($project->research_mode === 'online')
                    <a href="{{ route('openalex.index', ['project' => $project->id]) }}" class="rm-secondary-link text-xs" wire:navigate><flux:icon.magnifying-glass class="size-4" /> Cari artikel</a>
                @endif
                <flux:modal.trigger name="upload-pdf">
                    <button type="button" class="{{ $papers->isEmpty() ? 'rm-primary-link' : 'rm-secondary-link text-xs' }} disabled:opacity-50" @disabled($collectionLocked)><flux:icon.document-plus class="size-4" /> Tambahkan PDF</button>
                </flux:modal.trigger>
                <a href="{{ route('projects.literature.references', $project) }}" class="rm-secondary-link text-xs" wire:navigate><flux:icon.book-open class="size-4" /> Daftar pustaka</a>
            </div>
        </div>
        @if($papers->isNotEmpty())
            <div class="space-y-2 border-b border-line px-5 py-4">
                <label for="source-search" class="sr-only">Cari dalam koleksi literatur</label>
                <div class="grid items-center gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                <div class="relative">
                    <flux:icon.magnifying-glass class="pointer-events-none absolute left-3 top-3 size-4 text-muted" />
                    <input id="source-search" type="search" x-model="search" x-on:input="selectedPapers = []" class="rm-input pl-10!" placeholder="Cari judul atau penulis…">
                </div>
                <select aria-label="Filter status analisis" x-model="status" x-on:change="selectedPapers = []" class="rm-input">
                    <option value="">Semua status analisis</option>
                    <option value="pending">Belum dianalisis</option>
                    <option value="ready">Sudah dianalisis</option>
                    <option value="check">Perlu ditinjau ulang</option>
                </select>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2" x-cloak x-show="search.trim() || status || (!selectedPapers.length && !@js($collectionLocked) && pendingPdfs().length)">
                    <div class="flex flex-wrap items-center gap-3" x-show="search.trim() || status">
                        <p role="status" class="text-xs text-muted" x-text="countMatches() + ' dari {{ $papers->count() }} artikel cocok'"></p>
                        <button type="button" class="min-h-10 text-sm font-medium text-accent-content hover:underline" x-on:click="search = ''; status = ''; selectedPapers = []; document.getElementById('source-search').focus()">Hapus filter</button>
                    </div>
                    @unless($collectionLocked)
                        <button type="button" class="min-h-10 text-sm font-medium text-accent-content hover:underline" x-show="!selectedPapers.length && pendingPdfs().length" x-on:click="selectedPapers = pendingPdfs(); $nextTick(() => $refs.selection.focus())">
                            Pilih <span x-text="pendingPdfs().length"></span> artikel yang belum dianalisis
                        </button>
                    @endunless
                </div>
                @if($batch)
                    @include('research.analysis-batch')
                @endif
            </div>
            <div class="rm-selection flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-line bg-surface-soft px-3 py-2 sm:px-5" x-ref="selection" tabindex="-1" role="group" aria-label="Tindakan untuk artikel terpilih" x-cloak x-show="selectedPapers.length > 0">
                    <div role="status" class="text-sm">
                        <span x-text="selectedPapers.length">0</span> artikel dipilih
                        <p class="text-xs text-muted" x-show="selectedPapers.length > selectedPdfs.length">Hanya PDF yang sudah diindeks yang dapat dianalisis.</p>
                        <p class="text-xs text-danger" x-show="selectedPapers.length > limit">Pilih maksimal <span x-text="limit"></span> artikel.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="min-h-11 rounded-lg px-3 text-sm text-muted hover:underline" x-on:click="selectedPapers = []">Batalkan pilihan</button>
                        <form method="POST" action="{{ route('projects.literature.destroy', $project) }}" x-on:submit="if (!selectedPapers.length || !window.confirm('Hapus ' + selectedPapers.length + ' artikel terpilih beserta PDF dan hasil analisis terkait dari proyek ini? Artikel pada proyek lain tidak ikut dihapus.')) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <template x-for="paperId in selectedPapers" :key="paperId"><input type="hidden" name="paper_ids[]" x-bind:value="paperId"></template>
                            <button type="submit" class="rm-secondary-link text-xs text-danger! disabled:opacity-50" x-bind:disabled="!selectedPapers.length || selectedPapers.length > limit || @js($collectionLocked)" @disabled($collectionLocked)><flux:icon.trash class="size-4" /> Hapus terpilih</button>
                        </form>
                        @if($indexedIds && !$collectionLocked)
                            <form method="POST" action="{{ route('projects.ai.store', $project) }}" x-show="selectedPdfs.length > 0">
                                @csrf
                                <input type="hidden" name="action" value="analyzing">
                                <template x-for="paperId in selectedPdfs" :key="paperId"><input type="hidden" name="paper_ids[]" x-bind:value="paperId"></template>
                                <button type="submit" class="rm-primary-link disabled:opacity-50" x-bind:disabled="!selectedPdfs.length || selectedPapers.length > limit"><flux:icon.sparkles class="size-4" /><span>Analisis <span x-text="selectedPdfs.length"></span> artikel</span></button>
                            </form>
                        @endif
                    </div>
            </div>
        @endif
        <div class="divide-y divide-line">
            @forelse($papers as $paper)
                @php
                    $pdf = $documents->firstWhere('paper_id', $paper->id);
                    $analysis = $analysesByPaper->get($paper->id);
                    $analysisState = $analysis ? ($analysis->evidence_level === 'full_text' ? 'ready' : 'check') : 'pending';
                    $paperGaps = $gapsByPaper[$paper->id] ?? collect();
                    $authors = collect($paper->authors ?? [])->map(fn ($author) => is_array($author) ? ($author['name'] ?? $author['display_name'] ?? '') : $author)->implode(', ');
                @endphp
                <article id="source-paper-{{ $paper->id }}" data-source-paper data-analysis="{{ $analysisState }}" data-source-search="{{ mb_strtolower($paper->title.' '.$authors) }}" class="rm-paper-row flex gap-1 px-2 py-4 sm:gap-3 sm:px-5 sm:py-5" x-show="matches($el)">
                    <label class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg hover:bg-surface-soft has-disabled:cursor-not-allowed">
                        <input type="checkbox" value="{{ $paper->id }}" x-model="selectedPapers" aria-label="Pilih artikel: {{ $paper->title }}" class="size-4 accent-accent disabled:opacity-50" @disabled($collectionLocked)>
                    </label>
                    <div class="min-w-0 flex-1">
                        <h3 class="pr-2 text-base font-semibold leading-6">
                            <a href="{{ route('projects.literature.show', [$project, $paper]) }}" class="break-words text-accent-content hover:underline" wire:navigate>
                                {{ $paper->title }}
                            </a>
                        </h3>
                        <div class="mt-2 flex flex-col items-start gap-3 sm:flex-row sm:justify-between">
                            <div class="min-w-0 flex-1">
                                <p class="break-words text-sm leading-5 text-muted">{{ $authors ?: 'Penulis belum tersedia' }} · {{ $paper->publication_year ?? 'Tahun belum tersedia' }}</p>
                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                                    <span>{{ $pdf ? (in_array($pdf->extraction_status, ['indexed', 'completed']) ? 'PDF siap dibaca' : 'PDF · '. __('document.'.$pdf->extraction_status)) : (trim((string) $paper->abstract) !== '' ? 'Abstrak tersedia · tanpa PDF' : 'Metadata saja · belum ada isi artikel') }}</span>
                                    @if($analysisState === 'check')
                                        <span class="rm-status rm-status-amber">Perlu ditinjau ulang</span>
                                    @elseif(data_get($analysis?->structured_analysis, 'analysis_status') === 'insufficient_evidence')
                                        <span class="text-warning">Bukti terbatas</span>
                                    @elseif($analysis && $actionRuns->get('analyzing:'.$paper->id)?->status !== 'completed')
                                        <span class="rm-status rm-status-green">Analisis tersimpan</span>
                                    @endif
                                </div>
                            </div>
                            <div class="min-w-0 sm:max-w-xs sm:shrink-0">
                                @include('research.ai-paper-action', ['compact' => true, 'sourceDocument' => $pdf])
                            </div>
                        </div>
                        @if($analysis || $paperGaps->isNotEmpty())
                            <div class="rm-paper-results">
                                @include('research.article-results', ['resultPrefix' => 'source-paper-'.$paper->id])
                            </div>
                        @endif
                    </div>
                </article>
            @empty
                <div class="px-5 py-9 text-center">
                    <flux:icon.document-text class="mx-auto size-8 text-muted" />
                    <h3 class="mt-3 text-sm font-semibold">Koleksi literatur masih kosong.</h3>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-muted">{{ $project->research_mode === 'online' ? 'Cari artikel melalui OpenAlex atau tambahkan PDF yang sudah Anda miliki.' : 'Tambahkan PDF yang sudah Anda miliki untuk mulai membaca dan menelaah sumber.' }}</p>
                </div>
            @endforelse
        </div>
        @if($papers->isNotEmpty())
            <div x-cloak x-show="(search.trim() || status) && countMatches() === 0" class="px-5 py-8 text-center text-sm text-muted">
                <p>Tidak ada artikel yang cocok dengan pencarian atau status ini.</p>
            </div>
        @endif
    </section>
    @include('research.matrix')

    @if($unassignedGaps->isNotEmpty())
        <details class="rm-disclosure">
            <summary>Kandidat celah belum tertaut ke artikel <span class="ml-2 text-xs font-normal text-muted">{{ $unassignedGaps->count() }} kandidat</span></summary>
            <div class="space-y-3 border-t border-line p-5">@include('research.gaps', ['gaps' => $unassignedGaps])</div>
        </details>
    @endif

    <section id="project-review" aria-labelledby="review-heading" class="rm-panel flex flex-wrap items-center justify-between gap-4 p-5">
        <div class="min-w-0 flex-1 basis-80">
            <h2 id="review-heading" class="rm-section-title">Tinjauan pustaka</h2>
            @if($reviewStale)
                <p class="mt-1 text-sm text-warning">Sumber atau pertanyaan penelitian telah berubah sejak draf terakhir.</p>
            @endif
            <p class="mt-1 text-sm leading-6 text-muted">
                @if($reviewBlocked)
                    Tunggu hingga PDF selesai diindeks sebelum menyusun draf.
                @elseif(!$ready)
                    Analisis setidaknya satu artikel dari PDF untuk mulai menyusun draf.
                @elseif(!$currentDraft)
                    Draf akan merangkum {{ $ready }} artikel, menjawab pertanyaan penelitian, dan menyertakan kutipan dari PDF.
                @elseif(!$hasClaims)
                    Draf belum memuat klaim untuk dinilai. Periksa hasil analisis dan kutipan PDF.
                @elseif($reviewerCount === 0)
                    Baca draf, lalu minta dua penilai memeriksa setiap klaim berdasarkan kutipan PDF.
                @elseif($reviewerCount === 1)
                    Penilaian pertama tersimpan. Penilai kedua dapat memeriksa klaim secara terpisah.
                @else
                    Kedua penilai sudah selesai. Lihat kesepakatan mereka dan unduh laporan evaluasi.
                @endif
            </p>
        </div>
        <div class="flex max-w-full flex-wrap items-center gap-2">
            @if($review)
                <a class="{{ $currentDraft && !$reviewerCount ? 'rm-primary-link' : 'rm-secondary-link' }}" href="{{ route('projects.reviews.show', [$project, $review]) }}" wire:navigate>Baca draf terakhir</a>
                @if($hasClaims)
                    <a class="{{ $reviewerCount ? 'rm-primary-link' : 'rm-secondary-link' }}" href="{{ route('projects.reviews.assessments', [$project, $review]) }}" wire:navigate>{{ $assessmentLabel }}</a>
                @endif
            @endif
            @if($ready || $actionRuns->has('reviewing:0'))
                @include('research.ai-action', ['action' => 'reviewing', 'paperId' => null, 'label' => 'Tinjauan pustaka', 'buttonLabel' => $reviewStale ? 'Perbarui tinjauan' : 'Buat tinjauan pustaka', 'rerunLabel' => $reviewStale ? 'Perbarui tinjauan' : 'Jalankan ulang', 'compact' => true, 'primary' => !$currentDraft && $ready, 'disabled' => !$ready || $reviewBlocked])
            @else
                <button type="button" disabled class="rm-secondary-link text-xs opacity-50">Buat tinjauan pustaka</button>
            @endif
        </div>
    </section>
    @include('research.collection-modals')
    @include('research.ai-poll')
</div>
