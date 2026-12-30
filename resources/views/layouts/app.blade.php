<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="mobile-web-app-capable" content="yes">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    @if (auth()->user()?->isRanger() || auth()->user()?->isCitizen())
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="fg-user-id" content="{{ auth()->id() }}">
        <meta name="fg-user-role" content="{{ auth()->user()->isRanger() ? 'ranger' : 'citizen' }}">
    @endif
    <title>@yield('title', 'ForestGuard')</title>
    <x-ui.theme-head />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="fg-app">
    <x-ui.app-shell :user="auth()->user()" :unread="$unreadNotificationCount ?? 0">
        @yield('content')
    </x-ui.app-shell>

    @if (session('status') || session('warning') || session('error') || $errors->any())
        <x-ui.toast :error="(bool) (session('warning') || session('error') || $errors->any())" :message="session('status') ?? session('warning') ?? session('error') ?? $errors->first()" />
    @endif

    <x-ui.drawer id="crud-confirmation" heading-id="crud-confirmation-title" title="Konfirmasi tindakan">
        <p id="crud-confirmation-message" class="mt-3"></p>
        <div class="mt-5 flex flex-wrap justify-end gap-3">
            <x-ui.btn data-confirm-cancel autofocus>Batal</x-ui.btn>
            <x-ui.btn data-confirm-continue variant="pri">Ya, lanjutkan</x-ui.btn>
        </div>
    </x-ui.drawer>

    @stack('scripts')
</body>
</html>
