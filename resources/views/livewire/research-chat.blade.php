@php
    $examples = [
        'Hitung jumlah artikel',
        'Tampilkan koleksi',
        'Cari artikel tentang generative AI',
        'Cari kata critical thinking dalam PDF',
        'Normalisasi DOI https://doi.org/10.3389/FRAI.2025.1571527',
    ];
@endphp
<div x-data="{ example(text) { if (!text) return; $wire.question = text; $wire.localOnly = true; $nextTick(() => $refs.question.focus()) } }"
    @class(['grid items-start gap-4 md:grid-cols-[minmax(0,1fr)_17rem]' => !$floating])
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
        <section id="research-chat-{{ $project->id }}" class="{{ $floating ? 'rm-chat-popup' : 'rm-panel rm-chat-full min-w-0' }}"
            aria-label="Percakapan proyek" wire:poll.5s.visible>
            <header class="flex shrink-0 items-start justify-between gap-3 border-b border-line p-4">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold">Asisten riset</h2>
                    <p class="mt-1 truncate text-xs text-muted" title="{{ $project->title }}">{{ $project->title }}</p>
                </div>
                @if($floating)
                    <a href="{{ route('projects.chat.index', $project) }}" title="Buka percakapan lengkap" aria-label="Buka percakapan lengkap" class="ml-auto inline-flex size-7 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-surface-soft hover:text-ink">
                        <flux:icon.arrows-pointing-out class="size-4" />
                    </a>
                    <button type="button" wire:click="toggle" class="-m-1 inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-surface-soft hover:text-ink" aria-label="Minimalkan percakapan">
                        <flux:icon.minus class="size-5" />
                    </button>
                @endif
            </header>

            <div class="rm-chat-messages" role="log" aria-label="Pesan percakapan" aria-live="polite" aria-relevant="additions text" tabindex="0">
                <div class="shrink-0 space-y-4">
                    @forelse($messages as $message)
                        @php
                            $localReply = $message->role === 'assistant' && $message->toolExecutionLogs->contains(
                                fn ($log) => in_array($log->tool_name, \App\Services\AI\OfflineToolRouter::TOOLS, true)
                            );
                        @endphp
                        <article wire:key="chat-message-{{ $message->id }}" class="{{ $message->role === 'user' ? 'ml-8 bg-surface-soft' : 'mr-4 border border-line bg-surface' }} rounded-xl p-3">
                            <div class="flex items-center justify-between gap-3 text-[11px] text-muted">
                                <span @class(['font-semibold', 'text-accent-content' => $localReply])>{{ $message->role === 'user' ? 'Anda' : ($localReply ? 'Alat lokal' : 'ResearchMate AI') }}</span>
                                <time datetime="{{ $message->created_at->toIso8601String() }}">{{ $message->created_at->format('H:i') }}</time>
                            </div>
                            @if($message->content)<p class="mt-2 whitespace-pre-wrap text-sm leading-6 [overflow-wrap:anywhere]">{{ $message->content }}</p>@endif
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

            <form method="POST" action="{{ route('projects.chat.store', $project) }}" wire:submit="sendQuestion" class="max-h-[55dvh] shrink-0 space-y-2 overflow-y-auto border-t border-line p-4">
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium">
                        <input type="checkbox" name="localOnly" value="1" wire:model="localOnly" @checked($localOnly) class="size-4 accent-accent" />
                        Alat lokal
                    </label>
                    <select x-on:change="example($event.target.value); $event.target.selectedIndex = 0" aria-label="Pilih contoh perintah lokal"
                        @class(['max-w-40 rounded-md border border-line bg-surface p-1 text-xs text-accent-content', 'md:hidden' => !$floating])>
                        <option value="">Contoh perintah</option>
                        @foreach($examples as $example)
                            <option value="{{ $example }}">{{ $example }}</option>
                        @endforeach
                    </select>
                </div>
                <label for="research-chat-question-{{ $project->id }}" class="sr-only">Pertanyaan Anda</label>
                <textarea id="research-chat-question-{{ $project->id }}" name="question" wire:model="question" x-ref="question" rows="2" x-bind:maxlength="$wire.localOnly ? 500 : 4000" required x-bind:placeholder="$wire.localOnly ? 'Misalnya, hitung jumlah artikel' : 'Tulis pertanyaan tentang sumber…'" class="rm-input resize-none text-sm"></textarea>
                @error('question')<p role="alert" class="text-xs text-danger">{{ $message }}</p>@enderror
                <div class="flex items-center justify-between gap-3">
                    @if(config('ai.chat_provider') === 'senopati')
                        <p class="text-[11px] leading-4 text-muted">
                            <span x-show="!$wire.localOnly">Pertanyaan dan cuplikan PDF dikirim ke Senopati ({{ config('ai.chat_model') }}) melalui internet. Centang Alat lokal untuk bekerja luring.</span>
                            <span x-show="$wire.localOnly">Alat lokal bekerja tanpa internet. Hapus centang untuk bertanya ke Senopati.</span>
                        </p>
                    @else
                        <p class="text-[11px] leading-4 text-muted" x-text="$wire.localOnly ? 'Hanya perintah lokal. Hapus centang untuk bertanya ke AI.' : 'Perintah lokal atau tanya AI tentang PDF.'"></p>
                    @endif
                    <button type="submit" class="rm-primary-link min-h-9 shrink-0 text-xs" wire:loading.attr="disabled" wire:target="sendQuestion">
                        <span wire:loading.remove wire:target="sendQuestion" x-text="$wire.localOnly ? 'Jalankan' : 'Kirim pertanyaan'">Kirim pertanyaan</span>
                        <span wire:loading wire:target="sendQuestion">Mengirim…</span>
                        <flux:icon.paper-airplane class="size-4" />
                    </button>
                </div>
            </form>
        </section>
        @unless($floating)
            <aside class="rm-panel hidden min-w-0 p-5 md:block" aria-label="Panduan alat lokal">
                <h2 class="rm-section-title">Perintah lokal</h2>
                <p class="mt-2 text-xs leading-5 text-muted">Pilih contoh untuk mengisi percakapan. Anda bisa mengubahnya sebelum menjalankan alat.</p>
                <div class="my-4 space-y-2">
                    @foreach($examples as $example)
                        <button type="button" x-on:click="example(@js($example))" class="block w-full rounded-lg border border-line p-3 text-left text-xs leading-5 text-accent-content [overflow-wrap:anywhere] hover:bg-surface-soft">{{ $example }}</button>
                    @endforeach
                </div>
                <p class="text-xs leading-5 text-muted">Alat hanya membaca proyek ini. Buka <strong>Aktivitas alat</strong> di bawah jawaban untuk melihat fungsi dan durasi eksekusi.</p>
            </aside>
        @endunless
    @endif
</div>
