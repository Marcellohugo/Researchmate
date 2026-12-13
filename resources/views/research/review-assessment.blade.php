<x-layouts::app title="Penilaian klaim">
    @php
        $grades = \App\Services\Reports\DraftEvidence::GRADES;
        $questions = \App\Services\Reports\DraftEvaluation::QUESTIONS;
        $claims = $evaluation->claims;
        $citations = $evaluation->citations;
        $example = $evaluation->example;
    @endphp
    <div class="mx-auto max-w-4xl space-y-5">
        <x-research.project-nav :project="$project" section="Penilaian klaim">
            <x-slot:description><p class="rm-page-description">Draf {{ $run->finished_at?->translatedFormat('d M Y, H:i') }} · {{ count($claims) }} kalimat dari jawaban, sintesis, dan celah riset.</p></x-slot:description>
            <x-slot:action>
                <div class="flex flex-wrap items-center gap-2">
                    <a class="rm-secondary-link" href="{{ route('projects.reviews.show', [$project, $run]) }}" wire:navigate><flux:icon.arrow-left class="size-4" /> Kembali ke draf</a>
                    <flux:dropdown position="bottom" align="end">
                        <button type="button" class="rm-primary-link"><flux:icon.arrow-down-tray class="size-4" /> Unduh evaluasi <flux:icon.chevron-down class="size-4" /></button>
                        <flux:menu aria-label="Format laporan evaluasi">
                            @foreach(['pdf' => 'PDF', 'docx' => 'Word'] as $format => $label)
                                <flux:menu.item href="{{ route('projects.reviews.assessments.download', [$project, $run, $format]) }}" download>Unduh {{ $label }}</flux:menu.item>
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                </div>
            </x-slot:action>
        </x-research.project-nav>
        <details class="rm-panel p-5">
            <summary class="cursor-pointer font-semibold">Kinerja penyusunan draf</summary>
            <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach($evaluation->technical as $label => $value)
                    <div><dt class="text-sm text-muted">{{ $label }}</dt><dd class="mt-1 font-semibold">{{ $value }}</dd></div>
                @endforeach
            </dl>
            <p class="mt-4 text-sm leading-6 text-muted">{{ \App\Services\Reports\DraftEvaluation::SCOPE }}</p>
        </details>
        @if(!$claims)
            <p class="rm-panel p-5">Draf ini belum berisi klaim untuk dinilai.</p>
        @elseif($evaluation->reviewers)
            <section class="rm-panel p-5 sm:p-7">
                <h2 class="rm-section-title">Hasil dua penilai</h2>
                <dl class="mt-4 grid gap-5 sm:grid-cols-2">
                    @foreach($evaluation->agreement as $label => $value)
                        <div><dt class="text-sm text-muted">{{ $label }}</dt><dd class="mt-1 text-lg font-semibold">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-4 text-sm text-muted">Kesepakatan menghitung klaim yang mendapat nilai sama dari kedua penilai, termasuk jika keduanya memilih “Tidak didukung”.</p>
                @if($example)<a href="#assessment-{{ $example }}" class="rm-text-link mt-4">Lihat contoh klaim yang perlu ditinjau <flux:icon.arrow-down class="size-4" /></a>@endif
            </section>
            @if($evaluation->reviewers[0]->qualitative || $evaluation->reviewers[1]->qualitative)
                <section class="rm-panel p-5 sm:p-7">
                    <h2 class="rm-section-title">Catatan kualitatif</h2>
                    <div class="mt-4 grid gap-5 sm:grid-cols-2">
                        @foreach($evaluation->reviewers as $reviewer)
                            <div class="min-w-0 break-words">
                                <h3 class="font-semibold">{{ $reviewer->reviewer }}</h3>
                                <dl class="mt-3 space-y-3 text-sm">
                                    @foreach($questions as $key => [$label])
                                        @if(filled($reviewer->qualitative[$key] ?? null))
                                            <div><dt class="font-medium text-muted">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line">{{ $reviewer->qualitative[$key] }}</dd></div>
                                        @endif
                                    @endforeach
                                </dl>
                                @if(!$reviewer->qualitative)<p class="text-sm text-muted">Tidak ada catatan umum.</p>@endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
            <section class="rm-panel divide-y divide-line" aria-label="Rincian per klaim">
                @foreach($claims as $key => $claim)
                    <details id="assessment-{{ $key }}" class="p-5" @if($key === $example) open @endif>
                        <summary class="cursor-pointer text-sm font-semibold"><span class="text-muted">{{ $loop->iteration }}.</span> {{ $claim['text'] }}</summary>
                        <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                            @foreach($evaluation->reviewers as $reviewer)
                                @php($rating = $reviewer->ratings[$key])
                                <div><dt class="text-xs font-medium text-muted">{{ $reviewer->reviewer }}</dt><dd class="mt-1 font-semibold">{{ $grades[$rating['grade']] }}</dd>
                                @if(filled($rating['note'] ?? null))<dd class="mt-1 break-words text-sm">{{ $rating['note'] }}</dd>@endif</div>
                            @endforeach
                        </dl>
                        @include('research.assessment-quotes')
                    </details>
                @endforeach
            </section>
        @else
            <form method="POST" action="{{ route('projects.reviews.assessments.store', [$project, $run]) }}" class="space-y-4" autocomplete="off">
                @csrf
                <div class="rm-panel p-5 sm:p-7">
                    <h2 class="rm-section-title">Penilai {{ $evaluation->reviewerCount + 1 }} dari 2</h2>
                    <p class="mt-2 text-sm leading-6 text-muted">Dua orang mengisi secara bergantian di perangkat ini. Hasil dan catatan muncul di sini dan di laporan setelah penilai kedua selesai.</p>
                    <div class="mt-4 max-w-md"><label for="reviewer" class="rm-label">Nama atau kode penilai</label>
                        <input id="reviewer" name="reviewer" value="{{ old('reviewer') }}" required maxlength="80" autocomplete="off" class="rm-input"></div>
                    <p class="mt-4 text-sm leading-6">Pilih <strong>didukung penuh</strong> jika kutipan mendukung seluruh isi kalimat, <strong>sebagian</strong> jika hanya sebagian isinya didukung, dan <strong>tidak didukung</strong> jika bukti tidak menjawab atau bertentangan dengan klaim.</p>
                </div>
                @foreach($claims as $key => $claim)
                    <fieldset class="rm-panel min-w-0 p-5 sm:p-7" aria-labelledby="claim-{{ $key }}"
                        x-data="{ grade: @js(old('ratings.'.$key.'.grade', '')) }">
                        <p class="text-xs text-muted">{{ $claim['section'] }} · {{ $loop->iteration }} dari {{ count($claims) }}</p>
                        <h3 id="claim-{{ $key }}" class="mt-2 text-base font-semibold">{{ $claim['text'] }}</h3>
                        @include('research.assessment-quotes')
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach($grades as $grade => $label)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm has-checked:border-accent has-checked:bg-surface-soft">
                                    <input type="radio" class="accent-accent" name="ratings[{{ $key }}][grade]" value="{{ $grade }}" x-model="grade" @checked(old("ratings.$key.grade") === $grade) required> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @error("ratings.$key.grade")<p class="rm-error">{{ $message }}</p>@enderror
                        <label for="note-{{ $key }}" class="rm-label mt-4">Alasan <span class="font-normal text-muted" x-text="grade === 'full' ? '(opsional)' : grade ? '(wajib)' : '(wajib jika dukungan kurang)'">(wajib jika dukungan kurang)</span></label>
                        <textarea id="note-{{ $key }}" name="ratings[{{ $key }}][note]" rows="2" maxlength="1000" class="rm-input"
                            x-bind:required="grade === 'partial' || grade === 'none'"
                            @error("ratings.$key.note") aria-invalid="true" aria-describedby="error-{{ $key }}" @enderror>{{ old("ratings.$key.note") }}</textarea>
                        @error("ratings.$key.note")<p class="rm-error" id="error-{{ $key }}">{{ $message }}</p>@enderror
                    </fieldset>
                @endforeach
                <details class="rm-panel p-5 sm:p-7" @if($errors->has('qualitative.*') || array_filter((array) old('qualitative', []))) open @endif>
                    <summary class="cursor-pointer font-semibold">Catatan kualitatif <span class="font-normal text-muted">· opsional</span></summary>
                    @if($evaluation->question)<p class="mt-4 rounded-lg bg-surface-soft p-3 text-sm">{{ $evaluation->question }}</p>@endif
                    <div class="mt-4 grid gap-5 sm:grid-cols-2">
                        @foreach($questions as $key => [$label, $prompt])
                            <div class="flex flex-col">
                                <label for="qualitative-{{ $key }}" class="rm-label">{{ $label }}</label>
                                <p id="prompt-{{ $key }}" class="mb-2 flex-1 text-sm text-muted">{{ $prompt }}</p>
                                <textarea id="qualitative-{{ $key }}" name="qualitative[{{ $key }}]" aria-describedby="prompt-{{ $key }}" maxlength="1000" rows="3" class="rm-input">{{ old('qualitative.'.$key) }}</textarea>
                                @error("qualitative.$key")<p class="rm-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </details>
                <button class="rm-primary-link" type="submit">Simpan penilaian</button>
            </form>
        @endif
    </div>
</x-layouts::app>
