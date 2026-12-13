<header class="fg-landing-nav">
    <div class="fg-bound fg-landing-nav__inner">
        <a href="{{ route('landing') }}" aria-label="ForestGuard, beranda"><x-ui.brand /></a>
        <nav aria-label="Navigasi halaman">
            <a href="#cara-kerja">Cara kerja</a>
            <a href="#fitur">Fitur</a>
            <a href="#offline">Offline</a>
            <a href="#faq">FAQ</a>
        </nav>
        <div class="fg-landing-actions">
            <x-ui.theme-toggle />
            <x-ui.btn :href="route('login')">Masuk</x-ui.btn>
            <x-ui.btn :href="route('register')" variant="pri">Daftar sebagai pelapor</x-ui.btn>
        </div>
    </div>
</header>
