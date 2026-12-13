<?php

// Komponen pengaturan tampilan; Flux mengelola pilihan light, dark, atau system melalui binding Alpine.

use Livewire\Component;
use Livewire\Attributes\Title;

new #[Title('Appearance settings')] class extends Component {
    //
}; ?>

<section class="rm-settings-page">
    @include('partials.settings-heading', ['title' => __('Appearance settings')])
    <div class="max-w-xl"><x-pages::settings.theme /></div>
</section>
