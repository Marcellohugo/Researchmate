@php($data = $analysis->structured_analysis ?? [])
<div class="space-y-4 text-sm leading-6">
    @if($analysis->evidence_level === 'abstract_only')<p class="rounded-lg bg-surface-soft p-3 text-xs leading-5 text-warning">Hasil lama ini hanya berdasarkan abstrak. Siapkan PDF lengkap dan jalankan analisis ulang untuk menelaah isi artikel.</p>@endif
    <div class="flex flex-wrap items-center gap-2">
        <x-research.status>{{ __('evidence.'.$analysis->evidence_level) }}</x-research.status>
        <span class="text-xs text-muted">Status bukti: {{ __('evidence.'.data_get($data, 'analysis_status', 'insufficient_evidence')) }}</span>
    </div>
    @if(data_get($data, 'analysis_status') === 'insufficient_evidence')
        <p class="rounded-lg bg-surface-soft px-3 py-2 text-xs leading-5 text-muted">
            @if(data_get($data, 'rejected_reference_count', 0) > 0)
                Sebagian kutipan usulan AI tidak cocok dengan teks PDF dan tidak digunakan.
            @else
                Belum cukup kutipan untuk mendukung seluruh analisis.
            @endif
            Periksa temuan pada PDF sebelum menggunakannya.
        </p>
    @endif

    <dl class="grid gap-4 sm:grid-cols-2">
        @foreach (['Metode' => 'methodology', 'Temuan utama' => 'main_findings', 'Tujuan penelitian' => 'research_objective', 'Desain penelitian' => 'research_design', 'Sampel' => 'sample', 'Variabel' => 'variables', 'Keterbatasan' => 'limitations', 'Rekomendasi' => 'recommendations'] as $label => $field)
            <div class="min-w-0">
                <dt class="text-xs font-medium text-muted">{{ $label }}</dt>
                <dd class="mt-1 whitespace-pre-line break-words">{{ is_array(data_get($data, $field)) ? implode('; ', data_get($data, $field)) : (data_get($data, $field) ?: 'Tidak dilaporkan') }}</dd>
                @if($field === 'sample' && !empty($data['sample_note']))
                    <dd class="mt-1 text-xs leading-5 text-muted">{{ $data['sample_note'] }}</dd>
                @endif
            </div>
        @endforeach
    </dl>

    <details class="border-t border-line pt-3">
        <summary class="cursor-pointer text-xs font-medium text-accent-content">Bukti pendukung</summary>
        <p class="mt-3 text-xs leading-5 text-muted">Kutipan yang cocok belum menjamin ketepatan interpretasi. Periksa maknanya pada sumber asli.</p>
        @forelse (data_get($data, 'evidence_references', []) as $evidence)
            <div class="mt-3">
                @if (data_get($evidence, 'quote', data_get($evidence, 'evidence_text')))
                    <blockquote class="whitespace-pre-line break-words border-l-2 border-line pl-3">{{ data_get($evidence, 'quote', data_get($evidence, 'evidence_text')) }}</blockquote>
                @endif
                @if (data_get($evidence, 'chunk_id') && $analysis->evidence_level !== 'needs_human_review' && data_get($data, 'analysis_status') !== 'needs_human_review')
                    <a href="{{ route('projects.evidence', [$project, data_get($evidence, 'chunk_id')]) }}" class="mt-1 inline-flex text-xs font-medium text-accent-content" wire:navigate>
                        Buka sumber #{{ data_get($evidence, 'chunk_id') }}@if (data_get($evidence, 'page_number')) · hal. {{ data_get($evidence, 'page_number') }}@endif
                    </a>
                @elseif ($analysis->evidence_level === 'needs_human_review' || data_get($data, 'analysis_status') === 'needs_human_review')
                    <p class="mt-1 text-xs text-warning">Sumber telah berubah. Kutipan lama perlu ditinjau ulang.</p>
                @else
                    <p class="mt-1 text-xs text-muted">Bukti dari abstrak</p>
                @endif
            </div>
        @empty
            <p class="mt-3 text-sm text-muted">Belum ada kutipan pendukung yang tersedia.</p>
        @endforelse
    </details>

</div>
