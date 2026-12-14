<section class="fg-landing-hero">
    <x-ui.contour />
    <div class="fg-bound fg-landing-split">
        <div class="fg-landing-hero__copy">
            <h1>Dari laporan di lapangan ke keputusan pengelola, tanpa menunggu sinyal.</h1>
            <p>ForestGuard menyatukan patroli, pelaporan, verifikasi, dan pemantauan kawasan hutan Jawa Barat dalam satu alur kerja.</p>
            <div class="fg-landing-actions">
                <x-ui.btn :href="route('login')" variant="sig" size="lg">Masuk ke Dasbor <x-ui.icon name="arrow-right" size="18" /></x-ui.btn>
                <x-ui.btn href="#cara-kerja" variant="inverse" size="lg">Lihat cara kerja</x-ui.btn>
            </div>
            <a class="fg-hero-report" href="{{ route('register') }}">Laporkan kejadian <x-ui.icon name="arrow-right" size="16" /></a>
        </div>

        <figure class="fg-product">
            <img src="{{ asset('images/forestguard/dasbor.webp') }}"
                 srcset="{{ asset('images/forestguard/dasbor-mobile.webp') }} 720w, {{ asset('images/forestguard/dasbor.webp') }} 1000w"
                 sizes="(max-width: 680px) calc(100vw - 50px), 580px"
                 alt="Dasbor ForestGuard dengan ringkasan kasus, peta sebaran, dan antrean verifikasi" width="1000" height="692" fetchpriority="high">
            <figcaption>Tangkapan layar dasbor pengelola dengan data demo</figcaption>
        </figure>
    </div>
</section>
