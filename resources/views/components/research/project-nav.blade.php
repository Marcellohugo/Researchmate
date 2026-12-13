@props(['project', 'section' => null, 'showHeading' => true])
@php
    $projectHome = request()->routeIs('projects.show');
    $sectionLabel = $section ?? match (true) {
        request()->routeIs('projects.literature.references') => 'Daftar pustaka',
        request()->routeIs('projects.literature.edit') => 'Ubah metadata artikel',
        request()->routeIs('projects.chat.index') => 'Percakapan riset',
        request()->routeIs('projects.evidence') => 'Bukti sumber',
        default => 'Artikel',
    };
@endphp
<div class="space-y-4">
    <div class="space-y-2">
        <div class="flex min-w-0 items-center justify-between gap-3">
            <nav aria-label="Breadcrumb" class="flex min-w-0 items-center gap-2 text-xs text-muted">
                <a href="{{ route('dashboard') }}" class="shrink-0 hover:text-accent-content" wire:navigate>Dasbor</a>
                <flux:icon.chevron-right class="size-3 shrink-0" />
                @if($projectHome)
                    <span aria-current="page" class="truncate">{{ $project->title }}</span>
                @else
                    <a href="{{ route('projects.show', $project) }}" class="truncate hover:text-accent-content" wire:navigate>{{ $project->title }}</a>
                    <flux:icon.chevron-right class="size-3 shrink-0" />
                    <span aria-current="page" class="shrink-0">{{ $sectionLabel }}</span>
                @endif
            </nav>
            @unless(request()->routeIs('projects.chat.index'))
                @persist('project-chat-'.$project->id)
                    <livewire:research-chat :project="$project" :key="'project-chat-'.$project->id" />
                @endpersist
            @endunless
        </div>
        @if($showHeading)
        <div id="project-heading" @class(['rm-project-heading mt-4', 'rm-masthead' => $projectHome])>
            <div class="min-w-0">
                <h1 class="rm-page-title">{{ $projectHome ? $project->title : $sectionLabel }}</h1>
                @if($projectHome && $project->research_question)
                    <p class="rm-page-description line-clamp-2 break-words">{{ $project->research_question }}</p>
                @endif
                {{ $description ?? '' }}
            </div>
            {{ $action ?? '' }}
        </div>
        @endif
    </div>
    <x-research.notice />
</div>
