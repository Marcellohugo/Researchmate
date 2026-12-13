@php
    $dimensions = [
        'research_design' => 'Desain penelitian', 'sample' => 'Sampel',
        'methodology' => 'Metode', 'variables' => 'Variabel',
        'main_findings' => 'Temuan utama', 'limitations' => 'Keterbatasan',
    ];
    $matrix = [];
    foreach ($papers as $source) {
        $saved = $analysesByPaper->get($source->id);
        if ($saved?->evidence_level !== 'full_text') {
            continue;
        }
        $values = [];
        foreach ($dimensions as $field => $caption) {
            $value = $saved->structured_analysis[$field] ?? null;
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_string'));
            }
            $values[$field] = is_string($value) && trim($value) !== '' ? trim($value) : 'Tidak dilaporkan';
        }
        $matrix[] = [
            'title' => $source->title,
            'year' => $source->publication_year,
            'url' => route('projects.literature.show', [$project, $source]).'#article-analysis',
            'limited' => ($saved->structured_analysis['analysis_status'] ?? null) !== 'supported',
            'values' => $values,
        ];
    }
@endphp
@if(count($matrix) >= 2)
    <details id="project-matrix" class="rm-disclosure" x-data="{ articles: @js($matrix), pair: [0, 1], focusField: '' }"
        x-init="if (location.hash === '#project-matrix') $el.open = true">
        <summary><flux:icon.table-cells class="size-5 shrink-0 text-accent-content" /> Bandingkan artikel <span class="rm-count">{{ count($matrix) }} siap</span></summary>
        <div class="border-t border-line">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-5">
                <p class="text-sm text-muted">Bandingkan hasil analisis dua PDF. Klik judul untuk memeriksa sumber.</p>
                <select aria-label="Aspek perbandingan" class="rm-input sm:w-auto" x-model="focusField">
                    <option value="">Semua aspek</option>
                    @foreach($dimensions as $field => $caption)
                        <option value="{{ $field }}">{{ $caption }}</option>
                    @endforeach
                </select>
            </div>
            <table class="rm-matrix">
                <caption class="sr-only">Matriks perbandingan dua artikel dalam koleksi</caption>
                <thead>
                    <tr>
                        <th scope="col" class="hidden w-1/5 sm:table-cell">Aspek</th>
                        @foreach([0, 1] as $side)
                            <th scope="col">
                                @if(count($matrix) > 2)
                                    <div class="relative mb-2 flex min-h-10 w-fit items-center gap-2 rounded-lg border border-line bg-surface px-3 text-xs font-medium focus-within:outline-2 focus-within:outline-accent">
                                        Ganti artikel <flux:icon.chevron-down class="size-4" />
                                        <select class="absolute inset-0 size-full cursor-pointer opacity-0" aria-label="Ganti artikel {{ $side + 1 }}" x-model.number="pair[{{ $side }}]">
                                            @foreach($matrix as $index => $item)
                                                <option value="{{ $index }}" x-bind:disabled="pair[{{ 1 - $side }}] === {{ $index }}">{{ $item['title'] }} {{ $item['year'] ? '('.$item['year'].')' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                <a class="text-accent-content hover:underline" x-bind:href="articles[pair[{{ $side }}]].url" x-text="articles[pair[{{ $side }}]].title"></a>
                                <div class="mt-1 flex flex-wrap gap-x-2 text-xs font-normal">
                                    <span class="text-muted" x-text="articles[pair[{{ $side }}]].year"></span>
                                    <span class="text-warning" x-cloak x-show="articles[pair[{{ $side }}]].limited">Bukti terbatas</span>
                                </div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($dimensions as $field => $caption)
                        <tr x-show="!focusField || focusField === '{{ $field }}'">
                            <th class="hidden sm:table-cell" scope="row">{{ $caption }}</th>
                            @foreach([0, 1] as $side)
                                <td>
                                    <span class="mb-1 block text-xs font-semibold text-muted sm:hidden">{{ $caption }}</span>
                                    <span class="whitespace-pre-line" x-text="articles[pair[{{ $side }}]].values.{{ $field }}"></span>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="flex flex-wrap items-center justify-between gap-x-4 border-t border-line px-4 py-2 text-sm sm:px-5">
                <span class="text-muted">Tinjauan pustaka mencakup seluruh {{ count($matrix) }} artikel yang siap dirangkum.</span>
                <a href="#project-review" class="rm-text-link">Ke tinjauan pustaka <flux:icon.arrow-down class="size-4" /></a>
            </div>
        </div>
    </details>
@endif
