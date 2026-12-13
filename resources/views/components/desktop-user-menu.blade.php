{{-- Menu akun dari pengguna aktif: inisial, nama, email, tautan pengaturan, dan formulir logout POST dengan CSRF. --}}<flux:dropdown position="bottom" align="end" {{ $attributes }}>
    <flux:button variant="ghost" class="gap-2.5! px-1.5!" aria-label="Buka menu akun" data-test="sidebar-menu-button">
        <span x-text="account.initials" class="flex size-8 items-center justify-center rounded-full bg-surface-soft text-xs font-semibold text-accent-content">{{ auth()->user()->initials() }}</span>
        <span x-text="account.name" class="hidden max-w-32 truncate text-sm font-medium text-ink sm:block">{{ auth()->user()->name }}</span>
        <flux:icon.chevron-down variant="micro" class="hidden size-4 text-muted sm:block" />
    </flux:button>

    <flux:menu>
        <div class="px-2 py-2">
            <flux:heading x-text="account.name" class="max-w-56 truncate">{{ auth()->user()->name }}</flux:heading>
            <flux:text x-text="account.email" class="max-w-56 truncate text-xs!">{{ auth()->user()->email }}</flux:text>
        </div>
        <flux:menu.separator />
        <ui-submenu data-flux-menu-submenu>
            <flux:menu.item icon="sun" icon:trailing="chevron-left">Tampilan</flux:menu.item>
            <flux:menu position="left start">
                <flux:menu.radio.group x-data x-model="$flux.appearance" aria-label="Tampilan">
                    <flux:menu.radio value="light">{{ __('Light') }}</flux:menu.radio>
                    <flux:menu.radio value="dark">{{ __('Dark') }}</flux:menu.radio>
                    <flux:menu.radio value="system">{{ __('System') }}</flux:menu.radio>
                </flux:menu.radio.group>
            </flux:menu>
        </ui-submenu>
        <flux:menu.item :href="route('profile.edit')" icon="cog-6-tooth" wire:navigate>Pengaturan akun</flux:menu.item>
        <flux:menu.separator />
        {{-- Kirim data ke route atau aksi Livewire pada atribut form; nama input menjadi kunci validasi server. --}}<form method="POST" action="{{ route('logout') }}" class="w-full">
            {{-- Token CSRF melindungi pengiriman formulir; method spoofing dipakai bila route memerlukan PUT/DELETE. --}}@csrf
            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">Keluar</flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
