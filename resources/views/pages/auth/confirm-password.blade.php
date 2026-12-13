{{-- Form konfirmasi kata sandi POST ke Fortify sebelum membuka area akun yang sensitif. --}}<x-layouts::auth :title="__('Confirm password')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Confirm password')"
            :description="__('This is a secure area of the application. Please confirm your password before continuing.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />


        {{-- Kirim data ke route atau aksi Livewire pada atribut form; nama input menjadi kunci validasi server. --}}<form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
            {{-- Token CSRF melindungi pengiriman formulir; method spoofing dipakai bila route memerlukan PUT/DELETE. --}}@csrf

            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">
                {{ __('Confirm') }}
            </flux:button>
        </form>

        <flux:button variant="ghost" :href="route('profile.edit')" icon="arrow-left" class="w-full" wire:navigate>
            Kembali ke pengaturan akun
        </flux:button>
    </div>
</x-layouts::auth>
