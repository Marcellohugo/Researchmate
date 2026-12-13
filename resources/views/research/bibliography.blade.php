{{-- Daftar pustaka mengikuti style APA/IEEE terpilih; indeks citation menjaga tautan edit tetap sesuai urutan artikel dari controller. --}}<x-layouts::app title="Daftar pustaka">
    <div class="mx-auto max-w-4xl space-y-6">
        <x-research.project-nav :project="$project">
            <x-slot:description>
                <p class="rm-page-description">{{ $papers->count() }} artikel dalam koleksi. Impor berkas BibTeX atau RIS ke Zotero atau Mendeley.</p>
            </x-slot:description>
            <x-slot:action>
                @if($papers->isNotEmpty())
                    <flux:dropdown position="bottom" align="end">
                        <button type="button" class="rm-primary-link"><flux:icon.arrow-down-tray class="size-4" /> Unduh referensi <flux:icon.chevron-down class="size-4" /></button>
                        <flux:menu aria-label="Format referensi">
                            <flux:menu.item href="{{ route('projects.literature.references', [$project, 'style' => $style, 'download' => 1]) }}" download>Teks {{ strtoupper($style) }} (.txt)</flux:menu.item>
                            <flux:menu.item href="{{ route('projects.literature.references', [$project, 'style' => $style, 'format' => 'bibtex']) }}" download>BibTeX (.bib)</flux:menu.item>
                            <flux:menu.item href="{{ route('projects.literature.references', [$project, 'style' => $style, 'format' => 'ris']) }}" download>RIS (.ris)</flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                @endif
            </x-slot:action>
        </x-research.project-nav>
        <section class="rm-panel" aria-label="Sitasi proyek">
            <div class="space-y-5 p-5 sm:p-6">
                {{-- Kirim data ke route atau aksi Livewire pada atribut form; nama input menjadi kunci validasi server. --}}<form method="GET" action="{{ route('projects.literature.references', $project) }}" class="flex flex-wrap items-center gap-3">
                    <label for="citation-style" class="text-sm font-medium">Gaya sitasi</label><select id="citation-style" name="style" class="rm-input w-auto"><option value="apa" @selected($style === 'apa')>APA 7 (teks)</option><option value="ieee" @selected($style === 'ieee')>IEEE (teks)</option></select><button class="rm-secondary-link">Tampilkan</button>
                </form>
                <p class="max-w-prose text-sm leading-6 text-muted">Gaya sitasi berlaku untuk pratinjau dan unduhan teks. @if($style === 'ieee')Sesuaikan nomor IEEE dengan urutan sitasi dalam naskah. @endif</p>
                <div class="divide-y divide-line">
                    {{-- Ulangi koleksi dari controller; cabang @empty menyediakan tampilan saat koleksi tidak memiliki data. --}}@forelse($citations as $index => $citation)
                        <div class="space-y-3 py-4"><p class="break-words text-sm leading-7">@if($style === 'ieee')[{{ $index + 1 }}] @endif{{ $citation }}</p><a class="text-xs text-accent-content hover:underline" href="{{ route('projects.literature.edit', [$project, $papers[$index]]) }}" wire:navigate>Ubah metadata artikel</a></div>
                    {{-- Keadaan kosong memberi petunjuk saat hasil belum tersedia. --}}@empty
                        <p class="py-8 text-center text-sm text-muted">Tambahkan artikel atau PDF untuk membuat daftar pustaka.</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
</x-layouts::app>
