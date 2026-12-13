@php($editing = isset($project))
@php($inline = $inline ?? false)
<form method="POST" action="{{ $editing ? route('projects.update', $project) : route('projects.store') }}" @if($inline) id="project-edit-form" x-ref="projectEdit" @endif @class(['space-y-6 p-5 sm:p-6', 'rm-panel' => !$inline])>
    @csrf
    @if($editing) @method('PUT') @endif

    <fieldset class="space-y-6" @if($inline) x-bind:disabled="!editing || @js($projectEditLocked)" @disabled(!($projectFormErrors ?? false) || $projectEditLocked) @endif>
    <div class="grid gap-5 sm:grid-cols-2">
        @foreach (['title' => 'Judul riset', 'topic' => 'Topik penelitian'] as $field => $label)
            <div>
                <label for="{{ $field }}" class="rm-label">{{ $label }} *</label>
                <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $editing ? $project->$field : '') }}" class="rm-input" required maxlength="255">
                @error($field)<p class="rm-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div class="sm:col-span-2">
            <label for="research_question" class="rm-label">Pertanyaan penelitian *</label>
            <textarea id="research_question" name="research_question" rows="3" class="rm-input" maxlength="10000" required>{{ old('research_question', $editing ? $project->research_question : '') }}</textarea>
            @error('research_question')<p class="rm-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="target_papers" class="rm-label">Target jumlah artikel *</label>
            <input type="number" id="target_papers" name="target_papers" class="rm-input" aria-describedby="target-papers-hint" min="1" max="{{ config('ai.max_papers') }}" value="{{ old('target_papers', $editing ? $project->target_papers : config('ai.max_papers')) }}" required>
            <p id="target-papers-hint" class="mt-2 text-xs leading-5 text-muted">Jumlah artikel yang ingin Anda telaah dalam penelitian ini.</p>
            @error('target_papers')<p class="rm-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="language" class="rm-label">Bahasa hasil</label>
            <select id="language" name="language" class="rm-input">
                @foreach(['id' => 'Bahasa Indonesia', 'en' => 'Bahasa Inggris'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('language', $editing ? $project->language : 'id') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('language')<p class="rm-error">{{ $message }}</p>@enderror
        </div>
    </div>

    <details class="border-t border-line pt-5" @if($inline || $errors->hasAny(['discipline', 'keywords', 'description', 'objectives', 'year_from', 'year_to'])) open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-ink">Pengaturan tambahan <span class="font-normal text-muted">· opsional</span></summary>
        <div class="mt-5 grid gap-5 sm:grid-cols-2">
            @foreach (['keywords' => 'Kata kunci', 'discipline' => 'Disiplin ilmu'] as $field => $label)
                <div>
                    <label for="{{ $field }}" class="rm-label">{{ $label }}</label>
                    <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $editing ? $project->$field : '') }}" class="rm-input" maxlength="{{ $field === 'keywords' ? 2000 : 255 }}" placeholder="Belum ditentukan">
                    @error($field)<p class="rm-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @foreach (['year_from' => 'Tahun publikasi mulai', 'year_to' => 'Tahun publikasi akhir'] as $field => $label)
                <div>
                    <label for="{{ $field }}" class="rm-label">{{ $label }}</label>
                    <input type="number" id="{{ $field }}" name="{{ $field }}" min="1900" max="{{ date('Y') }}" value="{{ old($field, $editing ? $project->$field : '') }}" class="rm-input" placeholder="Terbuka">
                    @error($field)<p class="rm-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            @foreach (['description' => 'Deskripsi', 'objectives' => 'Tujuan penelitian'] as $field => $label)
                <div class="sm:col-span-2">
                    <label for="{{ $field }}" class="rm-label">{{ $label }}</label>
                    <textarea id="{{ $field }}" name="{{ $field }}" rows="3" class="rm-input" maxlength="{{ $field === 'description' ? 20000 : 10000 }}" placeholder="{{ $field === 'description' ? 'Belum ada deskripsi.' : 'Belum ditentukan' }}">{{ old($field, $editing ? $project->$field : '') }}</textarea>
                    @error($field)<p class="rm-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </details>
    </fieldset>

    <div class="flex flex-wrap gap-3 border-t border-line pt-5" @if($inline) x-cloak x-show="editing" @endif>
        <button class="rm-primary-link disabled:opacity-50" @disabled($inline && $projectEditLocked)>{{ $editing ? 'Simpan perubahan' : 'Buat proyek' }}</button>
        <a href="{{ $editing ? route('projects.show', $project) : route('dashboard') }}" class="rm-secondary-link" wire:navigate>Batal</a>
    </div>
</form>
