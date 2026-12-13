@php
    $versions = $drafts->mapWithKeys(fn ($draft, $index) => [$draft->id => 'Versi '.($index + 1)]);
@endphp
<details id="review-history" class="rm-disclosure" @if($comparison) open @endif>
    <summary><flux:icon.clock class="size-5 text-accent-content" /> Riwayat draf <span class="rm-count">{{ $drafts->count() }} versi</span></summary>
    <div class="border-t border-line px-5">
        @foreach($drafts->reverse() as $draft)
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-sm last:border-b-0">
                <p><strong>{{ $versions[$draft->id] }}</strong> · {{ ($draft->finished_at ?? $draft->created_at)?->translatedFormat('d M Y, H:i') }}</p>
                @if($run->id === $draft->id)
                    <span class="rm-status rm-status-blue">Sedang dibaca</span>
                @else
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
                        <a class="rm-text-link" href="{{ route('projects.reviews.show', [$project, $draft]) }}" wire:navigate>Baca <span class="sr-only">{{ $versions[$draft->id] }}</span></a>
                        <a class="rm-text-link" href="{{ route('projects.reviews.show', [$project, $run, 'compare' => $draft->id]) }}#review-diff">Bandingkan <span class="sr-only">dengan {{ $versions[$draft->id] }}</span></a>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
    @if($comparison)
        @php
            [$before, $after] = $comparison;
            $snapshots = array_map(fn ($version) => collect(\App\Services\Reports\DraftEvidence::report($version)['sections'])->keyBy('heading'), $comparison);
            $changes = [];
            foreach (['Cakupan tinjauan' => 'Cakupan'] + $shortTitles as $heading => $label) {
                $parts = array_map(fn ($snapshot) => $snapshot->get($heading)['paragraphs'] ?? [], $snapshots);
                if ($parts[0] !== $parts[1]) {
                    $changes[$label] = $parts;
                }
            }
            $oldIds = $before->workflow_state['paper_ids'] ?? [];
            $newIds = $after->workflow_state['paper_ids'] ?? [];
        @endphp
        <section id="review-diff" class="border-t border-line p-4 sm:p-5" aria-label="Perubahan antardraf">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="rm-section-title">{{ $versions[$before->id] }} → {{ $versions[$after->id] }}</h2>
                <a href="{{ route('projects.reviews.show', [$project, $run]) }}#review-history" class="rm-text-link">Tutup perbandingan</a>
            </div>
            <p class="mt-2 text-sm text-muted">{{ count(array_diff($newIds, $oldIds)) }} artikel ditambahkan · {{ count(array_diff($oldIds, $newIds)) }} artikel dikeluarkan. Nomor kutipan mengikuti setiap versi.</p>
            @forelse($changes as $label => $parts)
                <h3 class="mb-2 mt-5 text-sm font-semibold">{{ $label }}</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach($comparison as $side => $version)
                        <div class="min-w-0 space-y-2 rounded-lg bg-canvas p-4 text-sm leading-6 break-words">
                            <a href="{{ route('projects.reviews.show', [$project, $version]) }}" class="rm-text-link" wire:navigate>{{ $versions[$version->id] }} <flux:icon.arrow-right class="size-4" /></a>
                            @forelse($parts[$side] as $text)
                                <p @class(['text-muted' => in_array($text, $parts[1 - $side], true)])>{{ $text }}</p>
                            @empty
                                <p class="text-muted">Bagian ini belum tersedia.</p>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="pt-4 text-sm">Teks cakupan, jawaban, sintesis, dan celah riset sama pada kedua versi.</p>
            @endforelse
        </section>
    @endif
</details>
