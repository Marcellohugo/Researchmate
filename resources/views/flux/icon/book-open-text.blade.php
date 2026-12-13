{{-- Ikon buku terbuka Lucide; ukuran dan ketebalan garis mengikuti variant, sedangkan solid ditolak. --}}{{-- Credit: Lucide (https://lucide.dev) --}}

{{-- Deklarasikan properti komponen beserta nilai bawaan; atribut lainnya tersedia melalui $attributes. --}}@props([
    'variant' => 'outline',
])

@php
    // Lucide hanya menyediakan outline; tolak varian solid sebelum menghitung kelas.
    if ($variant === 'solid') {
        throw new \Exception('The "solid" variant is not supported in Lucide.');
    }

    // Petakan variant ke ukuran utilitas dan gabungkan atribut tambahan dari pemanggil.
    $classes = Flux::classes('shrink-0')->add(
        match ($variant) {
            'outline' => '[:where(&)]:size-6',
            'solid' => '[:where(&)]:size-6',
            'mini' => '[:where(&)]:size-5',
            'micro' => '[:where(&)]:size-4',
        },
    );

    // Ikon yang lebih kecil memakai garis lebih tebal agar tetap terbaca.
    $strokeWidth = match ($variant) {
        'outline' => 2,
        'mini' => 2.25,
        'micro' => 2.5,
    };
@endphp

<svg
    {{ $attributes->class($classes) }}
    data-flux-icon
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="{{ $strokeWidth }}"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    data-slot="icon"
>
    <path d="M12 7v14" />
    <path d="M16 12h2" />
    <path d="M16 8h2" />
    <path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" />
    <path d="M6 12h2" />
    <path d="M6 8h2" />
</svg>
