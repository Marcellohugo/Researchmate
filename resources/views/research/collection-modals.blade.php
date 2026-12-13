<flux:modal name="upload-pdf" x-data x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'upload-pdf-heading'); @js($errors->hasAny(['pdf', 'duplicate_title'])) && $nextTick(() => $flux.modal('upload-pdf').show())" focusable class="w-full max-w-xl" aria-labelledby="upload-pdf-heading">
    <form action="{{ route('projects.documents.store', $project) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
        @csrf
        <div class="pr-8">
            <h2 id="upload-pdf-heading" class="text-lg font-semibold">Tambahkan PDF</h2>
            <p class="mt-2 text-sm leading-6 text-muted">PDF yang diunggah akan masuk ke koleksi literatur proyek ini.</p>
        </div>
        <fieldset @disabled($collectionLocked) class="space-y-3 disabled:opacity-60">
            <label for="pdf" class="block text-sm font-medium">Dokumen PDF <span class="font-normal text-muted">· maksimal {{ config('ai.max_pdf_mb') }} MB</span></label>
            <input id="pdf" type="file" name="pdf" accept=".pdf,application/pdf" required class="rm-input" @error('pdf') aria-invalid="true" aria-describedby="pdf-error" @enderror>
            @error('pdf')<p id="pdf-error" role="alert" class="text-sm text-danger">{{ $message }}</p>@enderror
            @error('duplicate_title')
                <p role="alert" class="text-sm text-danger">{{ $message }}</p>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_same_title" value="1"> Ini artikel yang berbeda</label>
            @enderror
            <p class="text-xs leading-5 text-muted">PDF tersimpan privat. Gunakan teks yang dapat diseleksi; PDF hasil pindai perlu OCR terlebih dahulu.</p>
        </fieldset>
        @if($collectionLocked)<p class="text-xs leading-5 text-muted">PDF dikunci selama proses riset. Selesaikan atau batalkan proses untuk mengubah sumber.</p>@endif
        <div class="flex flex-wrap justify-end gap-2">
            <flux:modal.close><button type="button" class="rm-secondary-link">Batal</button></flux:modal.close>
            <button type="submit" class="rm-primary-link disabled:opacity-50" @disabled($collectionLocked)><flux:icon.arrow-up-tray class="size-4" /> Unggah dan indeks</button>
        </div>
    </form>
</flux:modal>
