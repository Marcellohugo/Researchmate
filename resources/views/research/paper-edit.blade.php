{{-- Form override metadata memakai PUT, mempertahankan old input, mengubah daftar penulis menjadi baris, dan menonaktifkan simpan selama run aktif. --}}<x-layouts::app title="Ubah metadata artikel">
    <div class="mx-auto max-w-3xl space-y-6">
        <x-research.project-nav :project="$project" />
        <div class="rm-panel">
            <div class="space-y-5 p-5 sm:p-6">
                @if($activeRun)
                    <p role="status" class="text-sm text-muted">Alur riset masih aktif. Selesaikan atau batalkan alur sebelum menyimpan metadata.</p>
                @endif
                {{-- Kirim data ke route atau aksi Livewire pada atribut form; nama input menjadi kunci validasi server. --}}<form method="POST" action="{{ route('projects.literature.update', [$project, $paper]) }}" class="space-y-5">
                    {{-- Token CSRF melindungi pengiriman formulir; method spoofing dipakai bila route memerlukan PUT/DELETE. --}}@csrf @method('PUT')
                    <div><label for="paper-title" class="mb-2 block text-sm font-medium">Judul artikel</label><textarea id="paper-title" name="title" class="rm-input min-h-24 w-full" required maxlength="2000">{{ old('title', $paper->title) }}</textarea></div>
                    @error('title_confirmation')
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_same_title" value="1"> Karya ini berbeda dari artikel berjudul sama di koleksi</label>
                    @enderror
                    <div>
                        <label for="paper-authors" class="mb-2 block text-sm font-medium">Penulis — satu nama per baris</label>
                        {{-- Terima penulis string maupun objek lalu bentuk satu penulis per baris, termasuk format keluarga dan nama depan. --}}@php($authorLines = collect($paper->authors ?? [])->map(fn($author) => is_array($author) ? (isset($author['family']) ? $author['family'].', '.($author['given'] ?? '') : ($author['name'] ?? $author['display_name'] ?? '')) : $author)->implode("\n"))
                        <textarea id="paper-authors" name="authors" class="rm-input min-h-32 w-full" maxlength="25500" aria-describedby="authors-help">{{ old('authors', $authorLines) }}</textarea>
                        <p id="authors-help" class="mt-2 text-xs text-muted">Untuk nama dengan beberapa bagian, gunakan “Nama keluarga, Nama depan” agar inisial sitasi tepat. Nama tunggal boleh ditulis apa adanya. Maksimal 100 penulis.</p>
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div><label for="paper-year" class="mb-2 block text-sm font-medium">Tahun terbit</label><input id="paper-year" type="number" name="publication_year" class="rm-input w-full" min="1500" max="{{ now()->year + 1 }}" value="{{ old('publication_year', $paper->publication_year) }}"></div>
                        <div><label for="paper-doi" class="mb-2 block text-sm font-medium">DOI</label><input id="paper-doi" name="doi" class="rm-input w-full" maxlength="255" placeholder="10.1234/artikel.2026" value="{{ old('doi', $paper->doi) }}"></div>
                    </div>
                    <div><label for="paper-journal" class="mb-2 block text-sm font-medium">Nama jurnal / publikasi</label><input id="paper-journal" name="journal_name" class="rm-input w-full" maxlength="255" value="{{ old('journal_name', $paper->journal_name) }}"></div>
                    <div class="grid gap-5 sm:grid-cols-3">
                        {{-- Bentuk elemen untuk setiap entri koleksi dengan urutan data yang diterima view. --}}@foreach(['volume' => 'Volume', 'issue' => 'Nomor', 'pages' => 'Halaman / nomor artikel'] as $field => $label)
                            <div><label for="paper-{{ $field }}" class="mb-2 block text-sm font-medium">{{ $label }}</label><input id="paper-{{ $field }}" name="{{ $field }}" class="rm-input w-full" maxlength="{{ $field === 'pages' ? 80 : 50 }}" value="{{ old($field, $paper->getAttribute($field)) }}"></div>
                        @endforeach
                    </div>
                    <div><label for="paper-source" class="mb-2 block text-sm font-medium">URL sumber</label><input id="paper-source" name="source_url" type="url" class="rm-input w-full" maxlength="4000" placeholder="https://..." value="{{ old('source_url', $paper->source_url) }}"></div>
                    <p class="text-sm leading-6 text-muted">Perubahan berlaku untuk daftar pustaka proyek ini. Kosongkan data yang belum diketahui.</p>
                    <div class="flex flex-wrap gap-3"><button type="submit" class="rm-primary-link disabled:opacity-50" @disabled($activeRun)>Simpan metadata</button><a class="rm-secondary-link" href="{{ route('projects.literature.show', [$project, $paper]) }}" wire:navigate>Kembali ke artikel</a></div>
                </form>
            </div>
        </div>
    </div>
</x-layouts::app>
