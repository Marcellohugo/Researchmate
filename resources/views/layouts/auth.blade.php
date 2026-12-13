{{-- Alias layout autentikasi yang meneruskan title dan slot ke varian simple. --}}<x-layouts::auth.simple :title="$title ?? null">
    {{ $slot }}
</x-layouts::auth.simple>
