{{-- Layout halaman aplikasi meneruskan title ke sidebar, meletakkan slot di landmark main, dan mempertahankan toast antar navigasi. --}}<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="min-w-0 px-4! pt-5! pb-6! sm:px-6! lg:px-8! lg:py-8!" id="main-content" tabindex="-1">
        <div class="mx-auto w-full max-w-[1120px]">
            {{ $slot }}
        </div>
    </flux:main>
</x-layouts::app.sidebar>
