@props(['user', 'unread' => 0])

@php
    $roleName = match (true) {
        $user?->isAdmin() => 'Pengelola',
        $user?->isRanger() => 'Ranger',
        default => 'Pelapor',
    };
    $navItems = match (true) {
        $user?->isAdmin() => [
            ['Dasbor', 'admin.dashboard', 'admin.dashboard', 'chart'],
            ['Peta GIS', 'admin.gis.index', 'admin.gis.*', 'map'],
            ['Kasus', 'admin.incidents.index', 'admin.incidents.*', 'clipboard'],
            ['Patroli', 'admin.patrols.index', 'admin.patrols.*', 'compass'],
            ['Pengelompokan Insiden', 'admin.incident-clusters.index', 'admin.incident-clusters.*', 'cluster'],
            ['Laporan PDF', 'admin.reports.index', 'admin.reports.*', 'file'],
            ['Pengguna', 'admin.users.index', 'admin.users.*', 'users'],
            ['Data Master', 'admin.master.forest-areas.index', 'admin.master.*', 'database'],
        ],
        $user?->isRanger() => [
            ['Beranda Ranger', 'ranger.home', 'ranger.home', 'home', 'Beranda'],
            ['Patroli', 'ranger.patrols.index', 'ranger.patrols.*', 'compass'],
            ['Kasus', 'ranger.cases.index', 'ranger.cases.*', 'clipboard'],
            ['Peta', 'ranger.gis.index', 'ranger.gis.*', 'map'],
            ['Sinkronisasi', 'sync.index', 'sync.*', 'sync', 'Sync'],
            ['Lapor Insiden', 'ranger.incidents.create', 'ranger.incidents.*', 'plus'],
        ],
        default => [
            ['Laporan Saya', 'citizen.home', 'citizen.home|citizen.incidents.show', 'home'],
            ['Buat Laporan', 'citizen.incidents.create', 'citizen.incidents.create', 'plus'],
            ['Sinkronisasi', 'sync.index', 'sync.*', 'sync'],
        ],
    };
@endphp

<a href="#konten-utama" class="fg-skip fg-btn">Lewati ke konten utama</a>
<div class="fg-shell {{ $user?->isAdmin() ? 'fg-admin' : 'fg-field-role' }}">
    <aside class="fg-sidebar">
        <a class="fg-sidebar__brand" href="{{ route($navItems[0][1]) }}"><x-ui.brand /></a>
        <nav class="fg-navigation" aria-label="Navigasi utama">
            @foreach ($navItems as [$label, $route, $pattern, $icon])
                <a href="{{ route($route) }}" @if ($user?->isRanger() && $route === 'sync.index') data-offline-nav="{{ route('ranger.home') }}#antrean-lokal" @endif
                   @if (request()->routeIs(...explode('|', $pattern))) aria-current="page" @endif>
                    <x-ui.icon :name="$icon" size="18" />
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="fg-account">
            <div class="fg-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user?->name ?? 'F', 0, 1)) }}</div>
            <div class="min-w-0">
                <p class="break-words font-semibold">{{ $user?->name }}</p>
                <p class="text-xs">{{ $roleName }}</p>
            </div>
        </div>
    </aside>

    <div class="fg-workspace">
        <header class="fg-toolbar">
            <a class="fg-mobile-brand" href="{{ route($navItems[0][1]) }}"><x-ui.brand /></a>
            <span class="fg-role">{{ $roleName }}</span>
            <div class="fg-toolbar__actions">
                @if ($user?->isRanger() || $user?->isCitizen())
                    <x-ui.sync-chip variant="mobile" />
                    @if ($user?->isRanger())
                        <a href="{{ route('ranger.home') }}#antrean-lokal" class="fg-sync" data-offline-header-pending hidden>0 tertunda</a>
                    @endif
                @endif
                <x-ui.theme-toggle />
                <x-ui.btn :href="route('notifications.index')" dusk="notification-bell" aria-label="Notifikasi" class="fg-icon-btn relative">
                    <x-ui.icon name="bell" size="18" />
                    @if ($unread > 0)
                        <span dusk="notification-badge" class="fg-notification-count">{{ $unread > 99 ? '99+' : $unread }}</span>
                    @endif
                </x-ui.btn>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-ui.btn type="submit" class="fg-logout">
                        <x-ui.icon name="log-out" size="18" />
                        <span>Keluar</span>
                    </x-ui.btn>
                </form>
            </div>
        </header>

        <main id="konten-utama" tabindex="-1" class="fg-main">{{ $slot }}</main>
    </div>

    <nav class="fg-bottom-nav" aria-label="Navigasi seluler">
        @foreach (array_slice($navItems, 0, $user?->isAdmin() ? 4 : 5) as $item)
            <a href="{{ route($item[1]) }}" @if ($user?->isRanger() && $item[1] === 'sync.index') data-offline-nav="{{ route('ranger.home') }}#antrean-lokal" @endif
               @if (request()->routeIs(...explode('|', $item[2]))) aria-current="page" @endif>
                <x-ui.icon :name="$item[3]" size="18" />
                {{ $item[4] ?? $item[0] }}
            </a>
        @endforeach
        @if ($user?->isAdmin())
            <details class="fg-mobile-more">
                <summary><x-ui.icon name="menu" size="18" /> Menu</summary>
                <div class="fg-navigation">
                    @foreach (array_slice($navItems, 4) as [$label, $route, $pattern, $icon])
                        <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-ui.icon :name="$icon" size="18" /> {{ $label }}
                        </a>
                    @endforeach
                </div>
            </details>
        @endif
    </nav>
</div>
