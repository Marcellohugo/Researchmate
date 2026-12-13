{{-- Badge status menerima tone netral secara bawaan; kelas warna digabung dengan atribut dan teks slot pemanggil. --}}@props(['tone' => 'neutral'])

<span {{ $attributes->class(['rm-status', 'rm-status-'.$tone]) }}>{{ $slot }}</span>