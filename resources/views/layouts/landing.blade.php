<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="ForestGuard menyatukan patroli, pelaporan, verifikasi, dan pemantauan kawasan hutan Jawa Barat dalam satu alur kerja.">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="ForestGuard — Pemantauan hutan Jawa Barat">
    <meta property="og:description" content="Dari laporan di lapangan ke keputusan pengelola, tanpa menunggu sinyal.">
    <meta property="og:url" content="{{ route('landing') }}">
    <meta property="og:image" content="{{ asset('images/forestguard/dasbor.webp') }}">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    <link rel="preload" href="/fonts/barlow-condensed-600.woff2" as="font" type="font/woff2" crossorigin>
    <title>@yield('title', 'ForestGuard — Pemantauan hutan Jawa Barat')</title>
    <x-ui.theme-head />
    @vite(['resources/css/public.css', 'resources/js/presentation.js'])
</head>
<body class="fg-landing">
    <a href="#konten-utama" class="fg-skip fg-btn">Lewati ke konten utama</a>
    @include('landing.navbar')
    <main id="konten-utama" tabindex="-1">
        @yield('content')
    </main>
    @include('landing.footer')
</body>
</html>
