<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    <title>@yield('title', 'ForestGuard')</title>
    <x-ui.theme-head />
    @vite(['resources/css/app.css', 'resources/js/presentation.js'])
</head>
<body>
    <a href="#konten-utama" class="fg-skip fg-btn">Lewati ke konten utama</a>
    <div class="fg-auth">
        <aside class="fg-auth__brand">
            <x-ui.contour />
            <a href="{{ url('/') }}"><x-ui.brand /></a>
            <p>Patroli dan pelaporan hutan Jawa Barat dalam satu alur kerja.</p>
        </aside>
        <main id="konten-utama" class="fg-auth__main" tabindex="-1">
            <div class="fg-auth__tools">
                <a href="{{ url('/') }}" class="fg-btn"><x-ui.icon name="arrow-left" size="16" /> Kembali ke beranda</a>
                <x-ui.theme-toggle />
            </div>
            <header class="mb-5">
                <h1>@yield('heading', 'Masuk ke akun')</h1>
            </header>
            @yield('content')
        </main>
    </div>
</body>
</html>
