@php
    $completedPlanning = $latestActions->get('planning');
    $plan = $completedPlanning?->research_plan;
@endphp
<section id="project-ai" class="rm-panel overflow-hidden" aria-labelledby="ai-heading">
    <div class="flex flex-wrap items-center justify-between gap-3 p-5">
        <div class="flex items-start gap-3">
            <span class="rm-icon-box"><flux:icon.clipboard-document-list class="size-5" /></span>
            <div><h2 id="ai-heading" class="rm-section-title">Rencana penelitian</h2>
            <p class="mt-1 text-sm leading-5 text-muted">Strategi pencarian dan kriteria pemilihan artikel untuk proyek ini.</p></div>
        </div>
        @include('research.ai-action', ['action' => 'planning', 'paperId' => null, 'label' => 'Rencana penelitian', 'buttonLabel' => 'Buat rencana', 'compact' => true, 'context' => 'Rencana penelitian', 'disabled' => false, 'withSources' => false])
    </div>
    @if(config('ai.chat_provider') === 'senopati')
        <p class="mx-5 mb-5 text-xs leading-5 text-muted">Untuk tugas AI, ResearchMate mengirim instruksi dan cuplikan dokumen yang relevan ke Senopati ({{ config('ai.chat_model') }}) melalui internet. Alat lokal tetap bisa digunakan tanpa internet.</p>
    @endif
    @if($aiBusy && !$batchActive)<p role="status" class="mx-5 mb-5 rounded-lg bg-surface-soft px-3 py-2 text-xs leading-5 text-muted">Satu permintaan sedang berjalan. Tunggu atau batalkan melalui tombol tugas yang aktif.</p>@endif
    @if($completedPlanning && $plan)
        <details class="border-t border-line px-5 py-3">
            <summary class="cursor-pointer text-sm font-medium text-accent-content">Lihat rencana penelitian <span class="ml-2 text-xs font-normal text-muted">{{ $completedPlanning->finished_at?->format('d M Y, H:i') }}</span></summary>
            <dl class="mt-4 grid gap-x-8 gap-y-5 rounded-lg bg-canvas p-4 text-sm leading-7 sm:grid-cols-2 sm:p-5">
                @foreach(['Pertanyaan penelitian' => 'research_question', 'Tujuan penelitian' => 'research_objectives', 'Kata kunci utama' => 'main_keywords', 'Kata kunci alternatif' => 'alternative_keywords', 'Kueri pencarian' => 'search_queries', 'Kriteria inklusi' => 'inclusion_criteria', 'Kriteria eksklusi' => 'exclusion_criteria', 'Saran jumlah artikel' => 'recommended_paper_count', 'Catatan' => 'planning_notes'] as $fieldLabel => $field)
                    @if(data_get($plan, $field))
                        <div class="min-w-0"><dt class="text-xs font-medium text-muted">{{ $fieldLabel }}</dt><dd class="mt-1 whitespace-pre-line break-words">{{ is_array(data_get($plan, $field)) ? implode("\n", data_get($plan, $field)) : data_get($plan, $field) }}</dd></div>
                    @endif
                @endforeach
            </dl>
        </details>
    @endif
</section>
