<x-layouts::app title="Proyek riset">
    @php($projectFormErrors = $errors->hasAny(['title', 'topic', 'research_question', 'research_mode', 'target_papers', 'language', 'keywords', 'discipline', 'year_from', 'year_to', 'description', 'objectives']))
    <div class="space-y-6" x-data="{ editing: @js($projectFormErrors && !$projectEditLocked) }">
        <x-research.project-nav :project="$project">
            <x-slot:action>
                <div class="flex max-w-full flex-wrap items-center gap-2">
                    <flux:modal.trigger name="project-settings">
                        <button type="button" class="rm-secondary-link" aria-haspopup="dialog"><flux:icon.document-text class="size-4" /> Detail penelitian</button>
                    </flux:modal.trigger>
                    <flux:dropdown position="bottom" align="end">
                    <button type="button" aria-label="Tindakan proyek lainnya" class="rm-secondary-link px-3!"><flux:icon.ellipsis-horizontal class="size-5" /></button>
                    <flux:menu>
                    <form action="{{ route('projects.destroy', $project) }}" method="POST" x-on:submit="if (!window.confirm('Hapus proyek beserta PDF dan seluruh hasil risetnya? Tindakan ini tidak dapat dibatalkan.')) $event.preventDefault()">
                        @csrf
                        @method('DELETE')
                        <flux:menu.item as="button" type="submit" variant="danger" icon="trash">Hapus proyek</flux:menu.item>
                    </form>
                    </flux:menu>
                    </flux:dropdown>
                </div>
            </x-slot:action>
        </x-research.project-nav>

        <flux:modal name="project-settings" x-data x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'project-settings-heading'); @js($projectFormErrors) && $nextTick(() => $flux.modal('project-settings').show())" focusable class="w-full max-w-4xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-0!">
            <section id="project-settings" aria-labelledby="project-settings-heading">
                <h2 id="project-settings-heading" class="border-b border-line p-5 pr-14 text-lg font-semibold sm:px-6">Detail penelitian</h2>
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5 sm:px-6">
                    <p class="text-xs text-muted">{{ $projectEditLocked ? 'Pengaturan dan koleksi terkunci selama permintaan AI masih berjalan.' : 'Tekan Ubah proyek untuk mengedit isian.' }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="rm-secondary-link disabled:cursor-not-allowed disabled:opacity-50" x-on:click="editing = true; $nextTick(() => $refs.projectEdit.querySelector('[name=title]').focus())" aria-controls="project-edit-form" x-bind:aria-expanded="editing" x-bind:disabled="editing || @js($projectEditLocked)" @disabled($projectEditLocked)><flux:icon.pencil class="size-4" /> Ubah proyek</button>
                        <flux:modal.trigger name="project-info">
                            <button type="button" class="rm-secondary-link" aria-haspopup="dialog"><flux:icon.information-circle class="size-4" /> Informasi proyek</button>
                        </flux:modal.trigger>
                    </div>
                </div>
                @if($projectEditLocked)
                    <form method="POST" action="{{ route('projects.workflow.cancel', $project) }}" class="px-5 pt-3 sm:px-6">
                        @csrf
                        <button class="text-xs font-medium text-danger hover:underline">Hentikan proses aktif</button>
                    </form>
                @endif
                @include('projects.form', ['inline' => true])
            </section>
        </flux:modal>
        <flux:modal name="project-info" x-data x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'project-info-heading')" focusable class="w-full max-w-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-0!">
            <section id="project-info" aria-labelledby="project-info-heading">
                <h2 id="project-info-heading" class="border-b border-line p-5 pr-14 text-lg font-semibold sm:px-6">Informasi proyek</h2>
                <dl class="grid gap-x-8 gap-y-5 p-5 text-sm sm:grid-cols-2 sm:p-6">
                    @foreach([
                        'Status proyek' => ['draft' => 'Draf', 'in_progress' => 'Dalam proses', 'completed' => 'Selesai'][$project->status] ?? __('workflow.'.$project->status),
                        'Artikel dalam koleksi' => $project->papers_count,
                        'Artikel dipilih' => $project->selected_papers_count,
                        'Dokumen PDF' => $project->documents_count,
                        'Laporan tersimpan' => $project->reports_count + $project->review_count,
                        'Dibuat' => $project->created_at?->format('d M Y, H:i') ?? 'Belum dicatat',
                        'Terakhir diperbarui' => $project->updated_at?->format('d M Y, H:i') ?? 'Belum dicatat',
                    ] as $label => $value)
                        <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="mt-1 break-words leading-6">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>
        </flux:modal>
        @include('research.collection')
    </div>
</x-layouts::app>
