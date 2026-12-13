<x-pages::settings.layout :heading="__('Appearance')" subheading="Pilih tema untuk perangkat ini." icon="sun">
    <flux:radio.group aria-label="Tema tampilan" x-data variant="segmented" x-model="$flux.appearance" class="rm-theme-options w-full">
        <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
        <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
        <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
    </flux:radio.group>
</x-pages::settings.layout>
