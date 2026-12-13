{{-- Metadata UTF-8/viewport, judul dengan nama aplikasi, favicon, aset Vite, dan inisialisasi preferensi tema Flux. --}}<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

@php($brand = config('app.name') === 'ResearchMate AI' ? 'ResearchMate' : config('app.name', 'ResearchMate'))
<title>{{ filled($title ?? null) ? __($title).' - '.$brand : $brand }}</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

{{-- Ambil URL aset hasil build atau dev server melalui integrasi Laravel Vite. --}}@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
