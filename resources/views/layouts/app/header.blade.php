{{-- Alias layout header yang meneruskan title dan slot ke layout sidebar aplikasi. --}}<x-layouts::app.sidebar :title="$title ?? null">
    {{ $slot }}
</x-layouts::app.sidebar>