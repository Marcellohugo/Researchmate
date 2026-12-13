@php
    $paperId = $paperId ?? null;
    $actionRun = $actionRuns->get($action.':'.($paperId ?? 0));
    $actionPending = $actionRun && !in_array($actionRun->status, ['completed', 'failed', 'cancelled'], true);
    $actionDisabled = $aiBusy || ($disabled ?? false);
    $withSources = $withSources ?? false;
    $compact = $compact ?? false;
    $actionContext = ($context ?? null) ?: $label;
    $submitLabel = $actionRun?->status === 'completed' ? ($rerunLabel ?? 'Jalankan ulang') : ($buttonLabel ?? $label);
    $isBatch = $actionPending && isset($actionRun->workflow_state['analysis_batch']);
    $buttonClass = ($primary ?? false) ? 'rm-primary-link' : 'rm-secondary-link text-xs';
@endphp
<div class="space-y-3" data-ai-action="{{ $action }}" @if($paperId) data-paper-id="{{ $paperId }}" @endif
    @if($actionPending)
        x-data="{ progress: @js($actionRun->progressPercentage()), statusLabel: @js(__('workflow.'.$actionRun->status)) }"
        x-on:ai-progress.window="if ($event.detail.id === {{ $actionRun->id }}) { progress = $event.detail.progress; statusLabel = $event.detail.status_label }"
    @endif>
    <div class="flex flex-wrap items-center justify-between gap-3">
        @unless($compact)
        <div class="min-w-0 flex-1">
            <h3 class="text-sm font-medium">{{ $label }}</h3>
            @if($description ?? null)<p class="mt-1 text-xs leading-5 text-muted">{{ $description }}</p>@endif
        </div>
        @endunless
        @if($actionPending)
            <div class="flex flex-wrap items-center gap-3">
                <span role="status" aria-live="polite" class="rm-status rm-status-blue"><flux:icon.arrow-path class="size-3 motion-safe:animate-spin" /><span x-text="statusLabel">{{ __('workflow.'.$actionRun->status) }}</span> · <span x-text="progress + '%'">{{ $actionRun->progressPercentage() }}%</span></span>
                @unless($isBatch && $compact)
                    <form method="POST" action="{{ route('projects.ai.cancel', [$project, $actionRun]) }}">
                        @csrf
                        <button type="submit" class="rm-secondary-link text-xs" aria-label="{{ $isBatch ? 'Batalkan antrean' : 'Batalkan '.$actionContext }}">{{ $isBatch ? 'Batalkan antrean' : 'Batalkan' }}</button>
                    </form>
                @endunless
            </div>
        @elseif($actionRun?->status === 'failed')
            <form method="POST" action="{{ route('projects.ai.retry', [$project, $actionRun]) }}">
                @csrf
                <button type="submit" class="{{ $buttonClass }} disabled:opacity-50" aria-label="Coba lagi: {{ $actionContext }}" @disabled($actionDisabled)><flux:icon.arrow-path class="size-4" /> Coba lagi</button>
            </form>
        @else
            <div class="flex flex-wrap items-center gap-3">
                @if($actionRun?->status === 'completed' && $action !== 'reviewing')
                    <span role="status" class="rm-status rm-status-green">Selesai · 100%</span>
                @endif
                <form method="POST" action="{{ route('projects.ai.store', $project) }}">
                    @csrf
                    <input type="hidden" name="action" value="{{ $action }}">
                    @if($paperId)<input type="hidden" name="paper_id" value="{{ $paperId }}">@endif
                    @if($withSources)<template x-for="sourceId in aiSources" :key="sourceId"><input type="hidden" name="paper_ids[]" x-bind:value="sourceId"></template>@endif
                    <button type="submit" class="{{ $buttonClass }} disabled:opacity-50" aria-label="{{ $submitLabel }}: {{ $actionContext }}" @disabled($actionDisabled) @if($withSources) x-bind:disabled="aiSources.length === 0 || @js($actionDisabled)" @endif><flux:icon.sparkles class="size-4" /> {{ $submitLabel }}</button>
                </form>
            </div>
        @endif
    </div>
    @if($actionRun?->status === 'failed')
        <p role="alert" class="break-words text-xs leading-5 text-danger">{{ data_get($actionRun->workflow_state, 'error') ?: 'Permintaan AI belum berhasil. Anda dapat mencobanya lagi.' }}</p>
    @elseif($actionRun?->status === 'cancelled')
        <p class="text-xs text-muted">Permintaan terakhir dibatalkan.</p>
    @endif
</div>
