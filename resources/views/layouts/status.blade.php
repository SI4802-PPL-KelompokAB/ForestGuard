<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="mobile-web-app-capable" content="yes">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    <title>@yield('title', 'ForestGuard')</title>
    <x-ui.theme-head />
    @if (file_exists(public_path('build/manifest.json')) || app()->isLocal())
        @vite(['resources/css/app.css', 'resources/js/presentation.js'])
    @endif
</head>
<body>
    <main class="fg-status">
        <x-ui.contour />
        <div class="fg-status__panel">
            <header class="mb-5 flex items-center justify-between gap-2">
                <x-ui.brand />
                <x-ui.theme-toggle />
            </header>
            @yield('content')
        </div>
    </main>
</body>
</html>
