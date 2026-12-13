<?php

// Komponen pemicu modal penghapusan akun; aksi penghapusan dan validasi berada pada komponen modal terpisah.

use Livewire\Component;

new class extends Component {}; ?>

<section class="rm-panel mt-5 p-5 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0">
            <h2 class="font-semibold text-ink">{{ __('Delete account') }}</h2>
            <p class="mt-1 text-sm leading-6 text-muted">Proyek, PDF, dan riwayat riset Anda akan dihapus secara permanen.</p>
        </div>
        <flux:modal.trigger name="confirm-user-deletion">
            <button type="button" class="rm-secondary-link text-danger!" data-test="delete-user-button" aria-haspopup="dialog">
                <flux:icon.trash class="size-4" /> {{ __('Delete account') }}
            </button>
        </flux:modal.trigger>
    </div>
    <livewire:pages::settings.delete-user-modal />
</section>
