@php
    $resultData = $analysis?->structured_analysis ?? [];
    $resultPrefix = $resultPrefix ?? 'source-paper-'.$paper->id;
    $articleGaps = collect(is_array($resultData['research_gaps'] ?? null) ? $resultData['research_gaps'] : [])->filter(fn ($gap) => is_array($gap));
    $legacyGaps = $paperGaps ?? collect();
    $sourceNeedsReview = $analysis && ($analysis->evidence_level === 'needs_human_review' || ($resultData['analysis_status'] ?? null) === 'needs_human_review');
@endphp
@if($analysis)
    <div class="mt-3 space-y-3">
        <details id="{{ $resultPrefix }}-analysis" class="rm-disclosure" @if($openAnalysis ?? false) open @endif>
            <summary>Hasil analisis</summary>
            <div class="border-t border-line p-4 sm:p-5">@include('research.paper-analysis', ['analysis' => $analysis])</div>
        </details>
        <details id="{{ $resultPrefix }}-synthesis" class="rm-disclosure">
            <summary>Sintesis artikel</summary>
            <div class="space-y-3 border-t border-line p-4 text-sm leading-7 sm:p-5">
                @if($sourceNeedsReview)<p class="rounded-lg bg-surface-soft p-3 text-xs leading-5 text-warning">Sumber artikel telah berubah atau dihapus. Sintesis dan kandidat celah tersimpan perlu ditinjau ulang.</p>@endif
                @if(($resultData['analysis_status'] ?? null) === 'insufficient_evidence')<p class="text-xs leading-5 text-warning">Bukti belum memadai untuk sebagian hasil. Periksa kutipan sumber sebelum menggunakan sintesis ini.</p>@endif
                @if(is_string($resultData['article_synthesis'] ?? null) && trim($resultData['article_synthesis']) !== '')
                    <p class="text-xs leading-5 text-muted">Hubungan tujuan, metode, temuan, dan keterbatasan dalam artikel ini.</p>
                    <p class="whitespace-pre-line break-words">{{ $resultData['article_synthesis'] }}</p>
                @elseif(array_key_exists('article_synthesis', $resultData))
                    <p class="text-muted">Analisis belum menghasilkan sintesis artikel yang didukung bukti memadai.</p>
                @else
                    <p class="text-muted">Sintesis artikel belum tersedia. Jalankan ulang Analisis artikel untuk melengkapinya dari PDF.</p>
                @endif
            </div>
        </details>
        <details id="{{ $resultPrefix }}-gaps" class="rm-disclosure">
            <summary>Kandidat celah riset @if($articleGaps->isNotEmpty())<span class="ml-1 text-xs font-normal text-muted">{{ $articleGaps->count() }} kandidat</span>@endif</summary>
            <div class="space-y-4 border-t border-line p-4 sm:p-5">
                @if($sourceNeedsReview)<p class="rounded-lg bg-surface-soft p-3 text-xs leading-5 text-warning">Sumber artikel telah berubah atau dihapus. Sintesis dan kandidat celah tersimpan perlu ditinjau ulang.</p>@endif
                @if($articleGaps->isNotEmpty())
                    <p class="text-xs leading-6 text-muted">Kandidat berdasarkan artikel ini. Perlu penelusuran tambahan untuk menilai apakah celah tersebut juga berlaku pada literatur yang lebih luas.</p>
                    @foreach($articleGaps as $gap)
                        <section class="space-y-3 rounded-lg border border-line p-4 text-sm leading-6">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <h4 class="min-w-0 break-words font-semibold">{{ $gap['title'] }}</h4>
                                <x-research.status tone="amber">{{ __('evidence.'.($sourceNeedsReview ? 'needs_human_review' : ($gap['review_status'] ?? 'needs_human_review'))) }}</x-research.status>
                            </div>
                            <p class="whitespace-pre-line break-words">{{ $gap['description'] }}</p>
                            <dl class="space-y-3 rounded-lg bg-canvas p-3">
                                @foreach(['Usulan pertanyaan penelitian' => 'proposed_question', 'Metodologi yang disarankan' => 'suggested_methodology'] as $fieldLabel => $field)
                                    <div><dt class="text-xs font-medium text-muted">{{ $fieldLabel }}</dt><dd class="mt-1 whitespace-pre-line break-words">{{ $gap[$field] ?? 'Tidak dilaporkan' }}</dd></div>
                                @endforeach
                            </dl>
                            @forelse($gap['evidence_references'] ?? [] as $reference)
                                <blockquote class="border-l-2 border-line pl-3 text-xs leading-6">
                                    <p class="whitespace-pre-line break-words">{{ data_get($reference, 'quote') }}</p>
                                    @if(!$sourceNeedsReview && data_get($reference, 'chunk_id'))
                                        <a href="{{ route('projects.evidence', [$project, data_get($reference, 'chunk_id')]) }}" class="mt-1 inline-block font-medium text-accent-content hover:underline" wire:navigate>Buka sumber #{{ data_get($reference, 'chunk_id') }}@if(data_get($reference, 'page_number')) · hal. {{ data_get($reference, 'page_number') }}@endif</a>
                                    @endif
                                </blockquote>
                            @empty
                                <p class="text-xs text-muted">Kutipan pendukung belum memadai. Tinjau kembali sumber aslinya.</p>
                            @endforelse
                        </section>
                    @endforeach
                @elseif(array_key_exists('research_gaps', $resultData))
                    <p class="text-sm leading-6 text-muted">Belum ada kandidat celah riset yang didukung dari analisis artikel ini.</p>
                @elseif($legacyGaps->isNotEmpty())
                    @include('research.gaps', ['gaps' => $legacyGaps])
                @else
                    <p class="text-sm leading-6 text-muted">Kandidat celah artikel belum tersedia. Jalankan ulang Analisis artikel untuk melengkapinya dari PDF.</p>
                @endif
            </div>
        </details>
    </div>
@elseif($legacyGaps->isNotEmpty())
    <details id="{{ $resultPrefix }}-gaps" class="rm-disclosure mt-3">
        <summary>Kandidat celah riset <span class="ml-1 text-xs font-normal text-muted">{{ $legacyGaps->count() }} kandidat</span></summary>
        <div class="space-y-3 border-t border-line p-4 sm:p-5">@include('research.gaps', ['gaps' => $legacyGaps])</div>
    </details>
@endif
