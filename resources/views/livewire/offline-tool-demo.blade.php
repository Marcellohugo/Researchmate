<div class="space-y-6">
    <header class="rm-page-header">
        <div>
            <h1 class="rm-page-title">Uji normalisasi DOI</h1>
            <p class="rm-page-description">Dalam demo luring ini, pola regex memilih alat tanpa memanggil LLM. Laravel menjalankan alat DOI yang sama dengan agen riset.</p>
        </div>
    </header>

    <div class="rm-panel grid overflow-hidden md:grid-cols-2">
        <form wire:submit="run" class="min-w-0 space-y-5 p-5 sm:p-7">
            <div class="flex flex-wrap items-center justify-between gap-x-3">
                <label for="demo-prompt" class="rm-section-title">Perintah</label>
                <button type="button" wire:click="restoreExample" class="rm-text-link">
                    <flux:icon.arrow-path class="size-4" /> Gunakan contoh
                </button>
            </div>
            <div>
                <textarea id="demo-prompt" wire:model="prompt" rows="4" maxlength="500" spellcheck="false"
                    aria-describedby="demo-hint @error('prompt') demo-error @enderror"
                    aria-invalid="{{ $errors->has('prompt') ? 'true' : 'false' }}"
                    class="rm-input resize-y leading-6"></textarea>
                <p id="demo-hint" class="mt-2 text-sm leading-6 text-muted">Masukkan satu DOI atau tautan doi.org. Untuk mencoba format yang salah, ketik <code class="text-ink">DOI: contoh</code>.</p>
            </div>
            <button type="submit" class="rm-primary-link w-full sm:w-auto">
                <flux:icon.play class="size-4" />
                <span wire:loading.remove wire:target="run">Jalankan alat</span>
                <span wire:loading wire:target="run">Memproses…</span>
            </button>
        </form>

        <section aria-labelledby="demo-results" class="min-w-0 border-t border-line bg-surface-soft/50 p-5 sm:p-7 md:border-t-0 md:border-l">
            <h2 id="demo-results" class="rm-section-title flex min-h-10 items-center gap-2">
                <flux:icon.command-line class="size-5 text-accent-content" /> Hasil eksekusi
            </h2>
            <div aria-live="polite" aria-atomic="true" class="mt-5">
                <p wire:dirty wire:target="prompt" class="text-sm text-muted">Jalankan kembali alat untuk melihat hasil perintah ini.</p>
                <div wire:dirty.remove wire:target="prompt">
                    @error('prompt')
                        <p class="font-semibold text-danger">Alat tidak dijalankan</p>
                        <p id="demo-error" class="mt-2 text-sm leading-6">{{ $message }}</p>
                    @else
                        @if ($execution)
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <code class="font-semibold text-accent-content">{{ $execution['tool'] }}</code>
                                @if ($execution['result']['doi'] === null)
                                    <span class="rm-status rm-status-amber">Format DOI tidak valid</span>
                                @else
                                    <span class="rm-status rm-status-green"><flux:icon.check-circle class="size-4" /> Selesai</span>
                                @endif
                            </div>
                            <dl class="mt-5 space-y-4">
                                @foreach (['arguments' => 'Argumen', 'result' => 'Hasil'] as $key => $label)
                                    <div>
                                        <dt class="rm-label">{{ $label }}</dt>
                                        <dd class="rounded-lg border border-line bg-surface p-3 text-sm leading-6 wrap-anywhere">
                                            <code>{{ json_encode($execution[$key], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</code>
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        @else
                            <p class="text-sm leading-6 text-muted">Jalankan contoh untuk melihat nama alat, argumen, dan hasil dalam format JSON.</p>
                        @endif
                    @enderror
                </div>
            </div>
        </section>
    </div>
    <p class="flex items-start gap-2 text-sm leading-6 text-muted">
        <flux:icon.signal-slash class="mt-1 size-4 shrink-0" />
        Alat menghapus awalan URL dan mengubah huruf menjadi huruf kecil. Alat tidak menghubungi penerbit atau menyimpan artikel ke koleksi.
    </p>
</div>
