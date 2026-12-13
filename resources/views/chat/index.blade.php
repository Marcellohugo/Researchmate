<x-layouts::app title="Percakapan riset">
    <div class="mx-auto max-w-4xl space-y-6">
        <x-research.project-nav :project="$project" />
        <livewire:research-chat :project="$project" :floating="false" />
    </div>
</x-layouts::app>
