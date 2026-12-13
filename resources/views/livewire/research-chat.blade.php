<div x-data
    x-on:research-chat-opened="$nextTick(() => $refs.question?.focus())"
    x-on:research-chat-closed="$nextTick(() => $refs.launcher?.focus())"
    x-on:keydown.escape.stop="if ($wire.floating && $wire.open) $wire.toggle()">
    @if($floating)
        <button type="button" class="rm-project-chat" wire:click="toggle" x-ref="launcher"
            aria-label="{{ $open ? 'Minimalkan percakapan proyek' : 'Buka percakapan proyek' }}" aria-controls="research-chat-{{ $project->id }}"
            aria-expanded="{{ $open ? 'true' : 'false' }}" wire:loading.attr="disabled" wire:target="toggle">
            <flux:icon.chat-bubble-left-right class="size-5" />
            <span>Percakapan</span>
        </button>
    @endif

    @if($open || !$floating)
        <section id="research-chat-{{ $project->id }}" class="{{ $floating ? 'rm-chat-popup' : 'rm-panel rm-chat-full' }}"
            aria-label="Percakapan proyek" wire:poll.5s.visible>
            <header class="flex shrink-0 items-start justify-between gap-3 border-b border-line p-4">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold">Asisten riset</h2>
                    <p class="mt-1 truncate text-xs text-muted" title="{{ $project->title }}">{{ $project->title }}</p>
                </div>
                @if($floating)
                    <button type="button" wire:click="toggle" class="-m-1 inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-surface-soft hover:text-ink" aria-label="Minimalkan percakapan">
                        <flux:icon.minus class="size-5" />
                    </button>
                @endif
            </header>

            <div class="rm-chat-messages" role="log" aria-label="Pesan percakapan" aria-live="polite" aria-relevant="additions text" tabindex="0">
                <div class="shrink-0 space-y-4">
                    @forelse($messages as $message)
                        <article wire:key="chat-message-{{ $message->id }}" class="{{ $message->role === 'user' ? 'ml-8 bg-surface-soft' : 'mr-4 border border-line bg-surface' }} rounded-xl p-3">
                            <div class="flex items-center justify-between gap-3 text-[11px] text-muted">
                                <span class="font-semibold">{{ $message->role === 'user' ? 'Anda' : 'ResearchMate AI' }}</span>
                                <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('H:i') }}</time>
                            </div>
                            @if($message->content)<p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6">{{ $message->content }}</p>@endif
                            @if($message->status === 'pending')
                                <p role="status" class="mt-2 text-xs leading-5 text-muted">Sedang menyiapkan jawaban…</p>
                            @elseif($message->evidence_status === 'needs_human_review' || in_array($message->status, ['failed', 'needs_human_review']))
                                <p role="alert" class="mt-2 text-xs leading-5 text-danger">{{ $message->error_message ?: 'Sumber perlu diverifikasi ulang karena dokumen telah berubah.' }}</p>
                            @endif
                            @if($message->evidence_status)
                                <p class="mt-2 text-[11px] leading-5 text-muted">Status bukti: {{ __('evidence.'.$message->evidence_status) }}</p>
                            @endif
                            @foreach(($message->evidence_status === 'needs_human_review' || $message->status === 'needs_human_review' ? [] : ($message->source_references ?? [])) as $source)
                                @if(data_get($source, 'chunk_id'))
                                    <a href="{{ route('projects.evidence', [$project, data_get($source, 'chunk_id')]) }}" target="_blank" rel="noopener noreferrer" class="mt-2 block break-words text-xs leading-5 text-accent-content hover:underline">Sumber #{{ data_get($source, 'chunk_id') }} · {{ data_get($source, 'title', data_get($source, 'original_filename', 'Dokumen')) }} @if(data_get($source, 'page_number'))· halaman {{ data_get($source, 'page_number') }}@endif ↗</a>
                                @endif
                            @endforeach
                            @if($message->role === 'assistant' && $message->toolExecutionLogs->isNotEmpty())
                                <details wire:ignore.self class="mt-3 border-t border-line pt-2 text-[11px] leading-5 text-muted">
                                    <summary class="cursor-pointer">Aktivitas alat ({{ $message->toolExecutionLogs->count() }})</summary>
                                    <ul class="mt-1 space-y-1">
                                        @foreach($message->toolExecutionLogs as $log)
                                            <li>
                                                {{ $log->tool_name }} · {{ $log->status }}
                                                @if($log->duration_ms !== null)
                                                    · {{ $log->duration_ms }} ms
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </article>
                    @empty
                        <div class="px-3 py-8 text-center">
                            <flux:icon.chat-bubble-left-right class="mx-auto size-8 text-muted" />
                            <h3 class="mt-3 text-sm font-semibold">Tanya sumber penelitian Anda</h3>
                            <p class="mt-2 text-xs leading-6 text-muted">Tanyakan metode, temuan, atau keterbatasan dari PDF yang sudah diindeks dalam proyek ini.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <form method="POST" action="{{ route('projects.chat.store', $project) }}" wire:submit="sendQuestion" class="shrink-0 space-y-2 border-t border-line p-4">
                @csrf
                <label for="research-chat-question-{{ $project->id }}" class="sr-only">Pertanyaan Anda</label>
                <textarea id="research-chat-question-{{ $project->id }}" name="question" wire:model="question" x-ref="question" rows="2" maxlength="4000" required placeholder="Tulis pertanyaan tentang sumber…" class="rm-input resize-none text-sm"></textarea>
                @error('question')<p role="alert" class="text-xs text-danger">{{ $message }}</p>@enderror
                <div class="flex items-center justify-between gap-3">
                    <p class="text-[11px] leading-4 text-muted">Jawaban berdasarkan PDF proyek.</p>
                    <button type="submit" class="rm-primary-link min-h-9 shrink-0 text-xs" wire:loading.attr="disabled" wire:target="sendQuestion">
                        <span wire:loading.remove wire:target="sendQuestion">Kirim pertanyaan</span>
                        <span wire:loading wire:target="sendQuestion">Mengirim…</span>
                        <flux:icon.paper-airplane class="size-4" />
                    </button>
                </div>
            </form>
        </section>
    @endif
</div>
