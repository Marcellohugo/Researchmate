{{-- Ikon chevron dua arah Lucide; variant menentukan ukuran dan ketebalan garis SVG. --}}{{-- Credit: Lucide (https://lucide.dev) --}}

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
    <path d="m7 15 5 5 5-5" />
    <path d="m7 9 5-5 5 5" />
</svg>
