<?php

// Komponen profil mengisi nama/email pengguna aktif, memvalidasi perubahan, dan mengosongkan verifikasi jika email berubah.

use App\Concerns\ProfileValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component
{
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    /**
     * Isi properti formulir dari akun pengguna aktif.
     */
    // Ambil data akun aktif sebagai nilai awal formulir profil.
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Perbarui profil pengguna aktif setelah normalisasi dan validasi.
     */
    // Normalisasi email, validasi, reset verifikasi bila email berubah, lalu simpan dan tampilkan toast.
    public function updateProfileInformation(): void
    {
        $user = Auth::user();
        $this->email = Str::lower($this->email);

        $validated = $this->validate($this->profileRules($user->id));

        $user->fill($validated);

        // Verifikasi email lama tidak dapat dipakai untuk alamat baru.
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('account-profile-updated', name: $user->name, email: $user->email, initials: $user->initials());
        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }
}; ?>

<section class="rm-settings-page">
    @include('partials.settings-heading', ['title' => 'Pengaturan akun'])

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:gap-5">
        <x-pages::settings.layout heading="Informasi profil" subheading="Gunakan alamat email ini untuk masuk." :initials="auth()->user()->initials()">
            <form wire:submit="updateProfileInformation" class="space-y-5">
                <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="name" />
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />
                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                    <span wire:dirty wire:target="name,email" class="text-xs text-muted">Perubahan belum disimpan</span>
                    <button type="submit" class="rm-primary-link" data-test="update-profile-button" wire:loading.attr="disabled" wire:target="updateProfileInformation">
                        <span wire:loading.remove wire:target="updateProfileInformation">Simpan profil</span>
                        <span wire:loading wire:target="updateProfileInformation">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </x-pages::settings.layout>
        <div class="min-w-0 space-y-4">
            <livewire:pages::settings.security :embedded="true" />
            <x-pages::settings.theme />
        </div>
    </div>

    <livewire:pages::settings.delete-user-form />
</section>
