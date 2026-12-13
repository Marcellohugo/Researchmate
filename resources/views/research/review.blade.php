<x-layouts::app title="Tinjauan pustaka">
    @php
        $sections = $report['sections'];
        $shortTitles = [
            'Jawaban atas pertanyaan penelitian' => 'Jawaban penelitian',
            'Sintesis temuan antarartikel' => 'Sintesis temuan',
            'Celah riset dan langkah berikutnya' => 'Celah riset',
        ];
    @endphp
    <div class="space-y-5">
        <x-research.project-nav :project="$project" section="Tinjauan pustaka">
            <x-slot:description>
                <p class="rm-page-description">Versi {{ $drafts->search(fn ($draft) => $draft->id === $run->id) + 1 }} · {{ ($run->finished_at ?? $run->created_at)?->translatedFormat('d M Y, H:i') }} · {{ count($run->workflow_state['paper_ids'] ?? []) }} artikel dianalisis</p>
            </x-slot:description>
            <x-slot:action>
                <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('projects.reviews.assessments', [$project, $run]) }}" class="rm-secondary-link" wire:navigate><flux:icon.clipboard-document-check class="size-4" /> Penilaian klaim</a>
                <flux:dropdown position="bottom" align="end">
                    <button type="button" class="rm-primary-link"><flux:icon.arrow-down-tray class="size-4" /> Unduh draf <flux:icon.chevron-down class="size-4" /></button>
                    <flux:menu aria-label="Format unduhan">
                        @foreach(['docx' => 'Word', 'pdf' => 'PDF', 'markdown' => 'Markdown'] as $format => $label)
                            <flux:menu.item href="{{ route('projects.reviews.show', [$project, $run, $format]) }}" download>Unduh {{ $label }}</flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
                </div>
            </x-slot:action>
        </x-research.project-nav>
        @if($drafts->count() > 1)
            @include('research.review-history')
        @endif

        <div class="rm-review-layout" x-data="{
            active: 0, expanded: false,
            syncSection() {
                const sections = [...this.$refs.paper.querySelectorAll('[data-review-section]')];
                const current = sections.filter(el => el.getBoundingClientRect().top <= 100).pop();
                this.active = current ? Number(current.dataset.reviewSection) : 0;
                if (innerHeight + scrollY >= document.documentElement.scrollHeight - 2) this.active = sections.length - 1;
            }
        }" x-init="$nextTick(() => syncSection())" x-on:scroll.window.throttle.100ms="syncSection()" x-on:resize.window.debounce="syncSection()">
            <nav class="rm-review-toc rm-panel" aria-label="Daftar isi tinjauan">
                <h2 class="hidden px-3 pb-3 font-semibold lg:block">Daftar isi</h2>
                <button type="button" class="flex min-h-11 w-full items-center justify-between px-2 font-semibold lg:hidden"
                    aria-controls="review-sections" x-bind:aria-expanded="expanded" x-on:click="expanded = !expanded">
                    Daftar isi <flux:icon.chevron-down class="size-4" x-bind:class="expanded && 'rotate-180'" />
                </button>
                <ul id="review-sections" class="rm-review-index" x-bind:class="{ 'max-lg:hidden': !expanded }">
                    @foreach($sections as $index => $section)
                        <li><a href="#review-section-{{ $index }}" x-bind:aria-current="active === {{ $index }} ? 'location' : null"
                            x-on:click="expanded = false">{{ $shortTitles[$section['heading']] ?? $section['heading'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <article x-ref="paper" aria-label="Isi tinjauan pustaka" class="rm-review-paper rm-panel">
                @foreach($sections as $index => $section)
                    @php
                        $scope = $section['heading'] === 'Cakupan tinjauan';
                    @endphp
                    <section id="review-section-{{ $index }}" data-review-section="{{ $index }}" tabindex="-1" aria-labelledby="review-title-{{ $index }}">
                        @if($scope && filled($section['paragraphs'][0] ?? null))
                            <div class="rm-review-question">
                                <p class="mb-1 text-sm font-semibold text-accent-content">Pertanyaan penelitian</p>
                                <p>{{ $section['paragraphs'][0] }}</p>
                            </div>
                        @endif
                        <h2 id="review-title-{{ $index }}">{{ $section['heading'] }}</h2>
                        @foreach($section['paragraphs'] as $line => $paragraph)
                            @continue($scope && $line === 0)
                            @if(isset($section['chunk_ids'][$line]))
                                <blockquote id="review-evidence-{{ $line + 1 }}" tabindex="-1" class="rm-review-quote">
                                    <p>{{ $paragraph }}</p>
                                    @if($availableChunks->has($section['chunk_ids'][$line]))
                                        <a class="rm-text-link" href="{{ route('projects.evidence', [$project, $section['chunk_ids'][$line], 'review' => $run->id, 'citation' => $line + 1]) }}">
                                            Lihat cuplikan PDF <flux:icon.arrow-right class="size-4" />
                                        </a>
                                    @else
                                        <p class="text-sm text-muted">Cuplikan ini sudah tidak tersedia di koleksi.</p>
                                    @endif
                                </blockquote>
                            @else
                                @php
                                    preg_match_all('/\[B(\d+)\]/', $paragraph, $matches);
                                    $refs = array_intersect_key($citations, array_flip($matches[1]));
                                @endphp
                                @if($refs)
                                    <div id="review-claim-{{ $index }}-{{ $line }}" tabindex="-1" x-data="{ opened: 0 }">
                                        <p class="rm-review-paragraph">
                                            @foreach(preg_split('/(\[B\d+\])/u', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE) as $part)
                                                @if(preg_match('/^\[B(\d+)\]$/', $part, $match) && isset($refs[(int) $match[1]]))
                                                    @php($number = (int) $match[1])
                                                    <a class="rm-review-cite" href="#review-evidence-{{ $number }}" aria-label="Lihat bukti {{ $number }}"
                                                        aria-controls="cite-{{ $index }}-{{ $line }}-{{ $number }}" x-bind:aria-expanded="opened === {{ $number }}"
                                                        x-on:click.prevent="opened = opened === {{ $number }} ? 0 : {{ $number }}">{{ $part }}</a>
                                                @else{{ $part }}@endif
                                            @endforeach
                                        </p>
                                        @foreach($refs as $number => $cite)
                                            <aside id="cite-{{ $index }}-{{ $line }}-{{ $number }}" class="rm-inline-evidence" x-cloak x-show="opened === {{ $number }}" aria-label="Bukti {{ $number }}">
                                                <p class="text-xs text-muted">{{ $cite['location'] }}</p>
                                                @if($cite['title'])<p class="mt-1 text-sm font-semibold">{{ $cite['title'] }}</p>@endif
                                                <blockquote class="my-3 leading-7">{{ $cite['quote'] }}</blockquote>
                                                <p class="text-xs text-muted">Indikasi dari teks · {{ $cite['kind'] }}</p>
                                                @if($chunk = $availableChunks->get($cite['chunk']))
                                                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2">
                                                        <a class="rm-text-link" href="{{ route('projects.evidence', [$project, $cite['chunk'], 'review' => $run->id, 'citation' => $number, 'section' => $index, 'line' => $line]) }}">Lihat cuplikan PDF</a>
                                                        <a class="rm-text-link" href="{{ route('projects.documents.show', [$project, $chunk->document_id]) }}{{ $chunk->page_number ? '#page='.$chunk->page_number : '' }}" target="_blank" rel="noopener">Buka PDF asli <span class="sr-only">(tab baru)</span><flux:icon.arrow-top-right-on-square class="size-4" /></a>
                                                    </div>
                                                @else<p class="mt-2 text-xs text-muted">Cuplikan ini sudah tidak tersedia di koleksi.</p>@endif
                                            </aside>
                                        @endforeach
                                    </div>
                                @else
                                    <p id="review-claim-{{ $index }}-{{ $line }}" class="rm-review-paragraph">{{ $paragraph }}</p>
                                @endif
                                @if(isset($flags[$index][$line]))
                                    <aside class="mt-3 max-w-prose rounded-lg border border-warning/30 px-4 py-3 text-sm leading-6 text-warning" aria-label="Pemeriksaan otomatis">
                                        <p class="flex items-center gap-2 font-semibold"><flux:icon.exclamation-triangle class="size-4" /> Perlu ditinjau</p>
                                        @foreach($flags[$index][$line] as $note)<p>{{ $note }}</p>@endforeach
                                    </aside>
                                @endif
                            @endif
                        @endforeach
                        @if($scope)
                            @php($flagged = array_sum(array_map('count', $flags)))
                            <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                                @if($flagged)
                                    <a class="rm-text-link" href="#review-claim-{{ array_key_first($flags) }}-{{ array_key_first(reset($flags)) }}">{{ $flagged }} paragraf perlu ditinjau <flux:icon.arrow-down class="size-4" /></a>
                                @endif
                                <span>Pemeriksaan otomatis hanya menandai indikasi. Nilai kecocokan klaim dengan membaca kutipan.</span>
                            </div>
                        @endif
                        @if($scope && $pendingCount > 0)
                            <a href="{{ route('projects.show', [$project, 'analysis' => 'pending']) }}#project-literature" class="rm-text-link mt-3" wire:navigate>Lihat {{ $pendingCount }} artikel yang belum dianalisis <flux:icon.arrow-right class="size-4" /></a>
                        @endif
                        @isset($section['table'])
                            <div class="rm-review-table">
                                <table>
                                    <thead><tr>@foreach($section['table']['headers'] as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                                    <tbody>@foreach($section['table']['rows'] as $row)
                                        <tr>@foreach($row as $cell)
                                            @if($loop->first)<th scope="row">{{ $cell }}</th>
                                            @else<td><span class="rm-cell-label" aria-hidden="true">{{ $section['table']['headers'][$loop->index] }}</span>{{ $cell }}</td>@endif
                                        @endforeach</tr>
                                    @endforeach</tbody>
                                </table>
                            </div>
                        @endisset
                    </section>
                @endforeach
                <a href="{{ route('projects.show', $project) }}#project-review" class="rm-text-link mt-5" wire:navigate><flux:icon.arrow-left class="size-4" /> Kembali ke proyek</a>
            </article>
        </div>
    </div>
</x-layouts::app>
