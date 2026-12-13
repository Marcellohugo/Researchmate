@if ($gaps->isNotEmpty())
    <p class="text-xs leading-6 text-muted">Kandidat ini perlu ditinjau dan diperkuat dengan penelusuran tambahan; belum membuktikan bahwa topik tersebut belum pernah diteliti.</p>
@endif

<div class="space-y-4">
    @forelse ($gaps as $gap)
        <article class="rm-panel p-5 sm:p-6">
            <div class="flex flex-wrap items-center gap-2">
                <x-research.status>{{ __('gap.'.$gap->category) }}</x-research.status>
                <x-research.status tone="amber">{{ __('evidence.'.$gap->review_status) }}</x-research.status>
            </div>
            <h3 class="mt-3 text-base font-semibold leading-6">{{ $gap->title }}</h3>
            <p class="mt-2 text-sm leading-6">{{ $gap->description }}</p>

            <dl class="mt-4 rounded-lg bg-canvas p-4 text-sm leading-6">
                <dt class="text-xs font-medium text-muted">Usulan pertanyaan penelitian</dt>
                <dd class="mt-1">{{ $gap->proposed_question ?: 'Tidak dilaporkan' }}</dd>
            </dl>

            <details class="mt-4">
                <summary class="cursor-pointer text-sm font-medium text-accent-content">Alasan, metode, dan bukti pendukung</summary>
                <div class="mt-4 space-y-5">
                    <dl class="grid gap-4 text-sm leading-6 sm:grid-cols-2">
                        @foreach (['Alasan' => $gap->rationale, 'Metodologi yang disarankan' => $gap->suggested_methodology, 'Batas bukti' => data_get($gap->supporting_evidence, 'limitations')] as $label => $value)
                            <div class="min-w-0">
                                <dt class="text-xs font-medium text-muted">{{ $label }}</dt>
                                <dd class="mt-1 whitespace-pre-line break-words">{{ $value ?: 'Tidak dilaporkan' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="border-t border-line pt-4">
                        <h4 class="text-sm font-medium">Bukti pendukung</h4>
                        @forelse (data_get($gap->supporting_evidence, 'references', []) as $source)
                            <div class="mt-3 text-sm leading-6">
                                @if (data_get($source, 'quote', data_get($source, 'evidence_text')))
                                    <blockquote class="whitespace-pre-line break-words border-l-2 border-line pl-3">{{ data_get($source, 'quote', data_get($source, 'evidence_text')) }}</blockquote>
                                @endif
                                @if (data_get($source, 'chunk_id') && !($sourceNeedsReview ?? false))
                                    <a href="{{ route('projects.evidence', [$project, data_get($source, 'chunk_id')]) }}" class="mt-1 inline-flex text-xs font-medium text-accent-content" wire:navigate>
                                        Buka sumber #{{ data_get($source, 'chunk_id') }}@if (data_get($source, 'page_number')) · hal. {{ data_get($source, 'page_number') }}@endif
                                    </a>
                                @elseif ($sourceNeedsReview ?? false)
                                    <p class="mt-1 text-xs text-warning">Sumber telah berubah. Kutipan lama perlu ditinjau ulang.</p>
                                @else
                                    <p class="mt-1 text-xs text-muted">Bukti dari abstrak</p>
                                @endif
                            </div>
                        @empty
                            <p class="mt-2 text-sm text-muted">Belum ada kutipan pendukung yang tersedia.</p>
                        @endforelse
                    </div>

                </div>
            </details>
        </article>
    @empty
        <div class="rm-panel px-5 py-8 text-center">
            <h3 class="text-sm font-medium">Belum ada kandidat celah</h3>
            <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-muted">Hasil akan muncul setelah sintesis dan pemeriksaan bukti selesai.</p>
        </div>
    @endforelse
</div>
