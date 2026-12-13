<?php

// Komponen penggantian kata sandi memvalidasi kata sandi lama/baru, menghapus input rahasia setelah proses, dan menampilkan toast.

use App\Concerns\PasswordValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Security settings')] class extends Component
{
    use PasswordValidationRules;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $embedded = false;

    /**
     * Perbarui kata sandi pengguna aktif setelah memeriksa kata sandi lama.
     */
    // Validasi kata sandi lama dan konfirmasi baru; cast model menyimpan kata sandi sebagai hash.
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
            // Hapus seluruh input kata sandi juga saat validasi gagal agar rahasia tidak tertinggal pada state komponen.
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated.'));
    }
}; ?>

<section @class(['rm-settings-page' => !$embedded])>
    @unless($embedded)
        @include('partials.settings-heading', ['title' => __('Security settings')])
    @endunless
    <details class="rm-disclosure rm-account-security" wire:ignore.self @if(!$embedded) open @endif>
        <summary>
            <span class="rm-account-symbol" aria-hidden="true"><flux:icon.lock-closed class="size-5" /></span>
            <span>{{ __('Update password') }}</span>
        </summary>
        <form method="POST" wire:submit="updatePassword" class="space-y-4 border-t border-line p-5">
            <flux:input wire:model="current_password" :label="__('Current password')" type="password" required autocomplete="current-password" viewable />
            <flux:input wire:model="password" :label="__('New password')" type="password" required autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}" viewable />
            <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" viewable />
            <div class="flex justify-end">
                <button type="submit" class="rm-primary-link" data-test="update-password-button" wire:loading.attr="disabled" wire:target="updatePassword">
                    <span wire:loading.remove wire:target="updatePassword">Simpan kata sandi</span>
                    <span wire:loading wire:target="updatePassword">Menyimpan…</span>
                </button>
            </div>
        </form>
    </details>
</section>
