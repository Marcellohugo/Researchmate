{{-- Header autentikasi menerima title dan description untuk judul halaman serta penjelasan formulir. --}}@props([
    'title',
    'description',
])

<div class="flex w-full flex-col text-center">
    <flux:heading size="xl" level="1">{{ $title }}</flux:heading>
    <flux:subheading>{{ $description }}</flux:subheading>
</div>
