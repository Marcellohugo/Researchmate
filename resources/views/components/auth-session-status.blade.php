{{-- Tampilkan status sesi hanya jika tersedia; gabungkan atribut pemanggil dengan kelas tampilan status. --}}@props([
    'status',
])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-green-600']) }}>
        {{ $status }}
    </div>
@endif
