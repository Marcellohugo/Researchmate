<div wire:poll.5s.visible class="space-y-4">
    <x-research.panel title="Aktivitas enam agen" subtitle="Status diperbarui otomatis selama panel ini terlihat.">
        @if($run)
            <p class="px-5 pt-4 text-xs text-muted">Proses #{{ $run->id }} · {{ __('workflow.'.$run->status) }}</p>
        @endif
        <ol class="divide-y divide-line px-5">
            @foreach($agents as $name => $label)
                @php($last = $steps->where('agent_name', $name)->last())
                @php($duration = $last?->status === 'running' && $last->started_at ? $last->started_at->diffInMilliseconds(now()) : $last?->duration_ms)
                <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3">
                    <span class="text-sm font-medium">{{ $loop->iteration }}. {{ $label }}</span>
                    <div class="flex items-center gap-3">
                        @if($duration !== null)
                            <span class="text-xs tabular-nums text-muted">{{ number_format($duration / 1000, 1) }} detik</span>
                        @endif
                        <x-research.status :tone="match($last?->status) { 'completed' => 'green', 'running' => 'blue', 'failed' => 'amber', default => 'neutral' }">{{ ['completed' => 'Selesai', 'running' => 'Berjalan', 'pending' => 'Menunggu', 'failed' => 'Gagal', 'cancelled' => 'Dibatalkan'][$last?->status ?? 'pending'] ?? $last?->status }}</x-research.status>
                    </div>
                </li>
            @endforeach
        </ol>
    </x-research.panel>
</div>
