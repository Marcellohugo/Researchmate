@php
    $analysisDocument = $sourceDocument ?? null;
    $analysisPreparing = in_array($analysisDocument?->extraction_status, ['downloading', 'queued', 'processing', 'pending'], true);
    $analysisUnavailable = $analysisPreparing || !in_array($paper->id, $fullTextPaperIds, true);
    $queueRun = $actionRuns->first();
    $queue = data_get($queueRun?->workflow_state, 'analysis_batch');
    $waiting = $queue && in_array($queueRun->status, ['analyzing', 'pending'], true)
        && in_array($paper->id, array_slice($queue['paper_ids'], $queue['index'] + 1), true);
@endphp
<div class="min-w-0">
    @if($waiting)
        <span role="status" class="rm-status rm-status-blue"><flux:icon.queue-list class="size-4" /> Dalam antrean</span>
    @else
    @include('research.ai-action', [
        'action' => 'analyzing', 'paperId' => $paper->id, 'label' => 'Analisis artikel',
        'description' => 'Telaah tujuan, metode, temuan, dan keterbatasan dari isi lengkap artikel.',
        'disabled' => $analysisUnavailable, 'withSources' => false,
        'compact' => $compact ?? false, 'context' => $paper->title,
    ])
    @if($analysisUnavailable)<p class="mt-2 max-w-xs text-xs leading-5 text-muted">{{ $analysisPreparing ? 'PDF sedang disiapkan.' : 'Isi lengkap artikel perlu diindeks sebelum analisis.' }}</p>@endif
    @endif
</div>
