@php
    $pendingActions = $actionRuns->filter(fn ($run) => !in_array($run->status, ['completed', 'failed', 'cancelled'], true))->map(fn ($run) => $run->only(['id', 'status']))->values();
    $pendingDocuments = (isset($documents) ? $documents : collect([$document ?? null])->filter())->whereIn('extraction_status', ['downloading', 'queued', 'pending', 'processing'])->pluck('id')->values();
@endphp
@if($pendingActions->isNotEmpty() || $pendingDocuments->isNotEmpty())
    <div aria-hidden="true" x-data="{
        pending: @js($pendingActions), documents: @js($pendingDocuments), timer: null,
        init() { this.timer = setInterval(() => this.refreshStatus(), 5000) },
        destroy() { clearInterval(this.timer) },
        async refreshStatus() {
            if (document.hidden) return;
            try {
                const response = await fetch(@js(route('api.projects.status', $project)), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!response.ok) return;
                const data = await response.json();
                for (const current of data.ai_actions ?? []) window.dispatchEvent(new CustomEvent('ai-progress', { detail: current }));
                if (this.pending.some(run => data.ai_actions?.some(current => current.id === run.id && ['completed', 'failed', 'cancelled'].includes(current.status)))) window.location.reload();
                if (this.documents.some(id => data.documents?.some(current => current.id === id && ['indexed', 'failed'].includes(current.extraction_status)))) window.location.reload();
            } catch (error) {}
        }
    }"></div>
@endif
