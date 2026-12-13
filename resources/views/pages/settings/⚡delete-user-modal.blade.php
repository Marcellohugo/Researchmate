<?php

// Modal konfirmasi penghapusan akun memvalidasi kata sandi, menghapus data secara transaksional, dan membersihkan indeks serta berkas setelah commit.

use App\Concerns\PasswordValidationRules;
use App\Jobs\PruneVectorIndex;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Hapus akun pengguna aktif setelah konfirmasi kata sandi.
     */
    // Validasi kata sandi sebelum menghapus akun serta relasinya dan mengakhiri sesi.
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        $user = Auth::user();
        abort_unless($user instanceof \App\Models\User, 401);
        DB::transaction(function () use ($user, $logout): void {
            // Kumpulkan ID/path sebelum cascade menghapus relasi agar indeks dan berkas dapat dibersihkan.
            $projectIds = $user->projects()->pluck('id')->all();
            $paths = \App\Models\Document::query()->whereIn('project_id', $projectIds)->pluck('storage_path')
                ->merge(\App\Models\ResearchArtifact::query()->whereIn('project_id', $projectIds)->pluck('storage_path'))->all();
            $logout();
            $user->delete();
            foreach ($projectIds as $projectId) {
                PruneVectorIndex::dispatch((int) $projectId)->afterCommit();
            }
            // Berkas hanya dihapus setelah transaksi berhasil karena filesystem tidak ikut rollback database.
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        });

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="w-full max-w-lg"
    x-data x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'delete-account-title')">
    {{-- Kirim data ke route atau aksi Livewire pada atribut form; nama input menjadi kunci validasi server. --}}<form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <h2 id="delete-account-title" class="rm-section-title pr-8">{{ __('Are you sure you want to delete your account?') }}</h2>

            <flux:subheading>
                {{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-4">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
