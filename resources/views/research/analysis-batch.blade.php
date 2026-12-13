@php
    $total = count($batch['paper_ids']);
    $failed = collect($batch['paper_ids'])->filter(function ($id) use ($actionRuns, $batch) {
        $attempt = $actionRuns->get('analyzing:'.$id);
        return $attempt?->status === 'failed' && data_get($attempt->workflow_state, 'analysis_batch.id') === $batch['id'];
    });
@endphp
@if($batchActive)
    <div class="flex flex-wrap items-center gap-4 rounded-lg bg-surface-soft p-3"
        x-data="{ current: @js($batchRun->progressPercentage()), get percent() { return Math.floor(({{ $batch['index'] }} * 100 + this.current) / {{ $total }}) } }"
        x-on:ai-progress.window="if ($event.detail.id === {{ $batchRun->id }}) current = $event.detail.progress">
        <div class="min-w-48 flex-1">
            <p class="flex flex-wrap items-center justify-between gap-2 text-sm font-medium" role="status">
                <span>Analisis artikel {{ $batch['index'] + 1 }} dari {{ $total }}</span>
                <span x-text="percent + '%'">{{ (int) floor(($batch['index'] * 100 + $batchRun->progressPercentage()) / $total) }}%</span>
            </p>
            <progress class="rm-batch-progress mt-2 block h-1.5 w-full overflow-hidden rounded-full accent-accent" max="100" value="0" x-bind:value="percent" aria-label="Progres antrean analisis"></progress>
            @if($failed->isNotEmpty())<p class="mt-1 text-xs text-muted">{{ $failed->count() }} gagal. Coba lagi setelah antrean selesai.</p>@endif
        </div>
        <form method="POST" action="{{ route('projects.ai.cancel', [$project, $batchRun]) }}">
            @csrf
            <button type="submit" class="rm-secondary-link text-xs">Batalkan antrean</button>
        </form>
    </div>
@elseif($failed->isNotEmpty())
    <p class="text-sm text-muted" role="status">
        {{ $failed->count() }} artikel gagal dianalisis.
        <a class="text-accent-content underline" href="#source-paper-{{ $failed->first() }}" x-on:click="search = ''; status = ''; selectedPapers = []">Lihat artikel yang gagal</a>
    </p>
@endif
