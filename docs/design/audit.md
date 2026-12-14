# Audit tampilan ForestGuard

Baseline diambil dari aplikasi Laravel 13.38.0 dengan PHP 8.4.27, Tailwind CSS 4 melalui plugin Vite, Blade, dan Leaflet 1.9.4. CSS awal berada di `resources/css/app.css`, dengan layout terpisah untuk aplikasi dan autentikasi. [Salinan prototipe gabungan](prototype/index.html)

## Kontrak tampilan

| Area | Selektor dan teks yang dipakai Dusk |
| --- | --- |
| Autentikasi | `#email`, `#password`, field `name` dan `password_confirmation`, tombol **Masuk**, **Daftar**, **Keluar** |
| Beranda dan notifikasi | `@notification-bell`, `@notification-badge`, `[data-dashboard-kpi-summary]`, `[data-kpi]`, `[data-kpi-value]`, `#year`, `#month`, `#dashboard-map` |
| Kasus dan laporan | Field `forest_area_id`, `description`, `photo`, `latitude`, `longitude`; **Kirim Laporan**, **Foto Bukti**, kode laporan dan status yang dirujuk tes |
| GPS dan peta | `#location-map`, `#btnGetLocation`, `#gpsStatus`, **Ambil Lokasi Saat Ini**, atribut `data-gis-*`, `[data-incident-marker]` dan popup Leaflet |
| Cluster | **Lihat cluster insiden**, **Detail cluster #…**, `@cluster-centroid`, `@cluster-member-count`, `@cluster-operation`, `@cluster-target`, `@cluster-save`, `@cluster-confirm`, `@cluster-cancel` |
| Patroli dan sinkronisasi | Atribut `data-patrol-*`, `data-offline-*`, `data-sync-*`, `[data-connectivity-badge]`, `[data-connectivity-text]`, tombol aksi patroli yang dirujuk Dusk |
| Data master dan pengguna | Nama field dan tombol **Simpan**, **Batal**, **Hapus**, serta penanda dialog konfirmasi |

Indeks selector lengkap dapat ditelusuri dari `tests/Browser/Pbi02AuthAndRbacTest.php` hingga `tests/Browser/Pbi29DashboardTest.php`. Atribut `data-*` pada form dan peta juga bagian dari kontrak JavaScript, termasuk bootstrap PWA, IndexedDB, dan antrean sinkronisasi.

[Tangkapan layar sebelum](screenshots/before/) dan [tangkapan layar sesudah](screenshots/after/) menggunakan Chrome dan database SQLite lokal dengan seeder proyek. Halaman Ranger dan warga direkam pada lebar 430 piksel, sedangkan Admin dan halaman publik direkam pada lebar 1440 piksel.

| Layar | Sebelum | Sesudah | Tema gelap |
| --- | --- | --- | --- |
| Landing publik | — | [Landing](screenshots/after/landing.webp) | [Landing](screenshots/after-dark/landing.webp) |
| Masuk | [Masuk](screenshots/before/masuk.webp) | [Masuk](screenshots/after/masuk.webp) | [Masuk](screenshots/after-dark/masuk.webp) |
| Dasbor pengelola | [Dasbor](screenshots/before/admin-dasbor.webp) | [Dasbor](screenshots/after/admin-dasbor.webp) | [Dasbor](screenshots/after-dark/admin-dasbor.webp) |
| Beranda Ranger | [Ranger](screenshots/before/ranger-beranda.webp) | [Ranger](screenshots/after/ranger-beranda.webp) | [Ranger](screenshots/after-dark/ranger-beranda.webp) |
| Laporan warga | [Warga](screenshots/before/warga-beranda.webp) | [Warga](screenshots/after/warga-beranda.webp) | [Warga](screenshots/after-dark/warga-beranda.webp) |
| Detail kasus | [Kasus](screenshots/before/admin-detail-kasus.webp) | [Kasus](screenshots/after/admin-detail-kasus.webp) | [Kasus](screenshots/after-dark/admin-detail-kasus.webp) |
| Form laporan | [Form](screenshots/before/ranger-laporan.webp) | [Form](screenshots/after/ranger-laporan.webp) | [Form](screenshots/after-dark/ranger-laporan.webp) |
| Peta GIS | [Peta](screenshots/before/admin-peta.webp) | [Peta](screenshots/after/admin-peta.webp) | [Peta](screenshots/after-dark/admin-peta.webp) |
| Cluster | [Cluster](screenshots/before/admin-cluster.webp) | [Cluster](screenshots/after/admin-cluster.webp) | — |
| Patroli | [Patroli](screenshots/before/ranger-patroli-detail.webp) | [Patroli](screenshots/after/ranger-patroli-detail.webp) | — |
| Sinkronisasi | [Antrean](screenshots/before/sinkronisasi.webp) | [Antrean](screenshots/after/sinkronisasi.webp) | — |
| Ekspor laporan | [Ekspor](screenshots/before/admin-ekspor.webp) | [Ekspor](screenshots/after/admin-ekspor.webp) | — |

## Keputusan implementasi

- Panduan komponen tersedia di `/?styleguide=1` saat `APP_ENV=local`. Route `/` sudah ada sebelumnya dan sekarang memiliki nama `landing`. Pengalihan pengguna yang sudah masuk tetap menggunakan `RoleHome`.
- Token oranye prototipe tetap digunakan. Teks pada tombol oranye menggunakan warna gelap di mode terang supaya kontrasnya memenuhi AA.
- Label visual stepper memakai bahasa Indonesia. Nama status baku yang dipakai alur kasus dan Dusk tetap terlihat pada lencana dan riwayat terkait. Tombol GPS mempertahankan teks **Ambil Lokasi Saat Ini** yang dirujuk Dusk.
- Peta GIS menggunakan warna tipe atau risiko dari data insiden yang sudah tersedia. Marker cluster tanpa detail risiko yang dikirim ke tampilan memakai pinus.
- Beranda Ranger membuka tugas aktif. Tombol mulai dan akhiri berada pada detail patroli yang sudah menangani GPS dan transisi offline.
- Bagian Tentang proyek dihapus sesuai permintaan pengguna. Landing kini memiliki 13 bagian. Angka hutan diperiksa pada sumber primer dan tautannya tampil di landing. [Kementerian Kehutanan](https://www.kehutanan.go.id/pers/kemenhut-beri-masukan-bagi-penyusunan-raperda-lingkungan-hidup-jawa-barat) · [Global Nature Watch](https://globalnaturewatch.org/dashboards/country/IDN/9/?category=forest-change&lang=id)

## Verifikasi

| Pemeriksaan | Hasil |
| --- | --- |
| Aset dan Blade | Vite build, kompilasi Blade, Pint, dan pemeriksaan diff lulus. |
| Lighthouse 13.8 mobile, tema terang | Accessibility **100**, Performance **99**, LCP 1,3 detik. [Laporan HTML](qa/lighthouse-mobile-terang.html) |
| Lighthouse 13.8 mobile, tema gelap | Accessibility **100**, Performance **100**, LCP 1,3 detik. [Laporan HTML](qa/lighthouse-mobile-gelap.html) |
| Responsif | 43 tampilan × 4 lebar × 2 tema = 344 pemeriksaan. Lebar 360, 768, 1280, dan 1536 piksel bebas scroll horizontal tingkat halaman. |
| Aksesibilitas aplikasi | 30 pemeriksaan axe untuk aturan WCAG A dan AA pada 15 tampilan utama di kedua tema. Temuan kontras terakhir diperbaiki dan diuji ulang tanpa temuan. Navigasi tab menggunakan tombol panah dan pilihan tema bertahan setelah halaman dimuat ulang. |
| Offline Ranger | Halaman laporan dimuat dari cache dalam tema gelap, foto dan lokasi manual disimpan di IndexedDB, antrean menampilkan satu laporan tertunda, permintaan sinkronisasi mengembalikan HTTP 200, dan laporan menjadi tersinkron. Ketiga keluarga font ditemukan di cache. |
| Laravel Dusk | **224 dari 224 skenario lulus** secara kumulatif. Eksekusi suite dalam delapan kelompok menghasilkan 219 keberhasilan. Lima skenario lulus setelah pengujian ulang terarah. Pemeriksaan akhir PBI-18 dan PBI-19 lulus **8 dari 8** setelah perbaikan indikator koneksi. |
| PHPUnit | 296 lulus, 8 dilewati, 3 gagal pada pemeriksaan penyimpanan privat foto. Ketiga kegagalan juga terjadi pada salinan baseline sebelum redesign. |

Pengujian ulang Dusk mencakup konfirmasi pembaruan investigasi (PBI-15 dan PBI-17), konfirmasi laporan Ranger (PBI-17), percobaan ulang antrean dengan driver database (PBI-20), dan laporan warga dalam cakupan Jawa Barat (PBI-26). Pengujian PBI-26 diulang dengan database bersih karena skenario menunggu ID laporan pertama. Data uji dan log mentah tersimpan di `.runtime/design-qa/`.

## Daftar berkas

Tangkapan layar tersedia pada galeri di atas. Daftar ini mencakup berkas implementasi dan laporan QA.

<details>
<summary>Buka daftar lengkap</summary>

- [docs/design/prototype/index.html](../../docs/design/prototype/index.html)
- [docs/design/qa/lighthouse-mobile-gelap.html](../../docs/design/qa/lighthouse-mobile-gelap.html)
- [docs/design/qa/lighthouse-mobile-terang.html](../../docs/design/qa/lighthouse-mobile-terang.html)
- [public/fonts/barlow-condensed-600.woff2](../../public/fonts/barlow-condensed-600.woff2)
- [public/fonts/barlow-condensed-700.woff2](../../public/fonts/barlow-condensed-700.woff2)
- [public/fonts/barlowcondensed-OFL.txt](../../public/fonts/barlowcondensed-OFL.txt)
- [public/fonts/ibm-plex-mono.woff2](../../public/fonts/ibm-plex-mono.woff2)
- [public/fonts/ibmplexmono-OFL.txt](../../public/fonts/ibmplexmono-OFL.txt)
- [public/fonts/public-sans.woff2](../../public/fonts/public-sans.woff2)
- [public/fonts/publicsans-OFL.txt](../../public/fonts/publicsans-OFL.txt)
- [public/icons/contour.svg](../../public/icons/contour.svg)
- [public/images/forestguard/dasbor-mobile.webp](../../public/images/forestguard/dasbor-mobile.webp)
- [public/images/forestguard/dasbor.webp](../../public/images/forestguard/dasbor.webp)
- [public/images/forestguard/pelapor.webp](../../public/images/forestguard/pelapor.webp)
- [public/images/forestguard/peta.webp](../../public/images/forestguard/peta.webp)
- [public/images/forestguard/ranger.webp](../../public/images/forestguard/ranger.webp)
- [public/images/forestguard/sinkronisasi.webp](../../public/images/forestguard/sinkronisasi.webp)
- [public/manifest.webmanifest](../../public/manifest.webmanifest)
- [public/sw.js](../../public/sw.js)
- [resources/css/app.css](../../resources/css/app.css)
- [resources/css/base.css](../../resources/css/base.css)
- [resources/css/landing.css](../../resources/css/landing.css)
- [resources/css/public.css](../../resources/css/public.css)
- [resources/css/shell.css](../../resources/css/shell.css)
- [resources/css/tokens.css](../../resources/css/tokens.css)
- [resources/css/ui.css](../../resources/css/ui.css)
- [resources/js/app.js](../../resources/js/app.js)
- [resources/js/dashboard.js](../../resources/js/dashboard.js)
- [resources/js/gis-map.js](../../resources/js/gis-map.js)
- [resources/js/incident-clusters-map.js](../../resources/js/incident-clusters-map.js)
- [resources/js/incident-palette.js](../../resources/js/incident-palette.js)
- [resources/js/location-picker.js](../../resources/js/location-picker.js)
- [resources/js/offline/connectivity.js](../../resources/js/offline/connectivity.js)
- [resources/js/presentation.js](../../resources/js/presentation.js)
- [resources/js/ranger-home.js](../../resources/js/ranger-home.js)
- [resources/views/admin/dashboard.blade.php](../../resources/views/admin/dashboard.blade.php)
- [resources/views/admin/incident-clusters/confirm-correction.blade.php](../../resources/views/admin/incident-clusters/confirm-correction.blade.php)
- [resources/views/admin/incident-clusters/history.blade.php](../../resources/views/admin/incident-clusters/history.blade.php)
- [resources/views/admin/incident-clusters/index.blade.php](../../resources/views/admin/incident-clusters/index.blade.php)
- [resources/views/admin/incident-clusters/show.blade.php](../../resources/views/admin/incident-clusters/show.blade.php)
- [resources/views/admin/incidents/index.blade.php](../../resources/views/admin/incidents/index.blade.php)
- [resources/views/admin/incidents/show.blade.php](../../resources/views/admin/incidents/show.blade.php)
- [resources/views/admin/master/_nav.blade.php](../../resources/views/admin/master/_nav.blade.php)
- [resources/views/admin/master/case-statuses/index.blade.php](../../resources/views/admin/master/case-statuses/index.blade.php)
- [resources/views/admin/master/checkpoints/create.blade.php](../../resources/views/admin/master/checkpoints/create.blade.php)
- [resources/views/admin/master/checkpoints/edit.blade.php](../../resources/views/admin/master/checkpoints/edit.blade.php)
- [resources/views/admin/master/checkpoints/index.blade.php](../../resources/views/admin/master/checkpoints/index.blade.php)
- [resources/views/admin/master/forest-areas/create.blade.php](../../resources/views/admin/master/forest-areas/create.blade.php)
- [resources/views/admin/master/forest-areas/edit.blade.php](../../resources/views/admin/master/forest-areas/edit.blade.php)
- [resources/views/admin/master/forest-areas/index.blade.php](../../resources/views/admin/master/forest-areas/index.blade.php)
- [resources/views/admin/master/incident-types/create.blade.php](../../resources/views/admin/master/incident-types/create.blade.php)
- [resources/views/admin/master/incident-types/edit.blade.php](../../resources/views/admin/master/incident-types/edit.blade.php)
- [resources/views/admin/master/incident-types/index.blade.php](../../resources/views/admin/master/incident-types/index.blade.php)
- [resources/views/admin/master/risk-levels/create.blade.php](../../resources/views/admin/master/risk-levels/create.blade.php)
- [resources/views/admin/master/risk-levels/edit.blade.php](../../resources/views/admin/master/risk-levels/edit.blade.php)
- [resources/views/admin/master/risk-levels/index.blade.php](../../resources/views/admin/master/risk-levels/index.blade.php)
- [resources/views/admin/patrols/index.blade.php](../../resources/views/admin/patrols/index.blade.php)
- [resources/views/admin/reports/index.blade.php](../../resources/views/admin/reports/index.blade.php)
- [resources/views/admin/users/create.blade.php](../../resources/views/admin/users/create.blade.php)
- [resources/views/admin/users/edit.blade.php](../../resources/views/admin/users/edit.blade.php)
- [resources/views/admin/users/index.blade.php](../../resources/views/admin/users/index.blade.php)
- [resources/views/auth/guest.blade.php](../../resources/views/auth/guest.blade.php)
- [resources/views/citizen/home.blade.php](../../resources/views/citizen/home.blade.php)
- [resources/views/citizen/incidents/create.blade.php](../../resources/views/citizen/incidents/create.blade.php)
- [resources/views/citizen/incidents/show.blade.php](../../resources/views/citizen/incidents/show.blade.php)
- [resources/views/components/button.blade.php](../../resources/views/components/button.blade.php)
- [resources/views/components/card.blade.php](../../resources/views/components/card.blade.php)
- [resources/views/components/gis-map-workspace.blade.php](../../resources/views/components/gis-map-workspace.blade.php)
- [resources/views/components/incident-progress.blade.php](../../resources/views/components/incident-progress.blade.php)
- [resources/views/components/incident-timeline.blade.php](../../resources/views/components/incident-timeline.blade.php)
- [resources/views/components/input.blade.php](../../resources/views/components/input.blade.php)
- [resources/views/components/location-picker.blade.php](../../resources/views/components/location-picker.blade.php)
- [resources/views/components/ui/app-shell.blade.php](../../resources/views/components/ui/app-shell.blade.php)
- [resources/views/components/ui/brand.blade.php](../../resources/views/components/ui/brand.blade.php)
- [resources/views/components/ui/btn.blade.php](../../resources/views/components/ui/btn.blade.php)
- [resources/views/components/ui/card.blade.php](../../resources/views/components/ui/card.blade.php)
- [resources/views/components/ui/contour.blade.php](../../resources/views/components/ui/contour.blade.php)
- [resources/views/components/ui/drawer.blade.php](../../resources/views/components/ui/drawer.blade.php)
- [resources/views/components/ui/empty-state.blade.php](../../resources/views/components/ui/empty-state.blade.php)
- [resources/views/components/ui/filter-bar.blade.php](../../resources/views/components/ui/filter-bar.blade.php)
- [resources/views/components/ui/form-field.blade.php](../../resources/views/components/ui/form-field.blade.php)
- [resources/views/components/ui/icon.blade.php](../../resources/views/components/ui/icon.blade.php)
- [resources/views/components/ui/kpi.blade.php](../../resources/views/components/ui/kpi.blade.php)
- [resources/views/components/ui/map-card.blade.php](../../resources/views/components/ui/map-card.blade.php)
- [resources/views/components/ui/page-header.blade.php](../../resources/views/components/ui/page-header.blade.php)
- [resources/views/components/ui/pill.blade.php](../../resources/views/components/ui/pill.blade.php)
- [resources/views/components/ui/skeleton.blade.php](../../resources/views/components/ui/skeleton.blade.php)
- [resources/views/components/ui/stepper.blade.php](../../resources/views/components/ui/stepper.blade.php)
- [resources/views/components/ui/sync-chip.blade.php](../../resources/views/components/ui/sync-chip.blade.php)
- [resources/views/components/ui/table.blade.php](../../resources/views/components/ui/table.blade.php)
- [resources/views/components/ui/tabs.blade.php](../../resources/views/components/ui/tabs.blade.php)
- [resources/views/components/ui/theme-head.blade.php](../../resources/views/components/ui/theme-head.blade.php)
- [resources/views/components/ui/theme-toggle.blade.php](../../resources/views/components/ui/theme-toggle.blade.php)
- [resources/views/components/ui/toast.blade.php](../../resources/views/components/ui/toast.blade.php)
- [resources/views/components/ui/type-badge.blade.php](../../resources/views/components/ui/type-badge.blade.php)
- [resources/views/errors/403.blade.php](../../resources/views/errors/403.blade.php)
- [resources/views/errors/404.blade.php](../../resources/views/errors/404.blade.php)
- [resources/views/errors/500.blade.php](../../resources/views/errors/500.blade.php)
- [resources/views/landing.blade.php](../../resources/views/landing.blade.php)
- [resources/views/landing/context.blade.php](../../resources/views/landing/context.blade.php)
- [resources/views/landing/cta.blade.php](../../resources/views/landing/cta.blade.php)
- [resources/views/landing/faq.blade.php](../../resources/views/landing/faq.blade.php)
- [resources/views/landing/features.blade.php](../../resources/views/landing/features.blade.php)
- [resources/views/landing/footer.blade.php](../../resources/views/landing/footer.blade.php)
- [resources/views/landing/hero.blade.php](../../resources/views/landing/hero.blade.php)
- [resources/views/landing/limitations.blade.php](../../resources/views/landing/limitations.blade.php)
- [resources/views/landing/map.blade.php](../../resources/views/landing/map.blade.php)
- [resources/views/landing/navbar.blade.php](../../resources/views/landing/navbar.blade.php)
- [resources/views/landing/offline.blade.php](../../resources/views/landing/offline.blade.php)
- [resources/views/landing/problems.blade.php](../../resources/views/landing/problems.blade.php)
- [resources/views/landing/sdg.blade.php](../../resources/views/landing/sdg.blade.php)
- [resources/views/landing/workflow.blade.php](../../resources/views/landing/workflow.blade.php)
- [resources/views/layouts/app.blade.php](../../resources/views/layouts/app.blade.php)
- [resources/views/layouts/guest.blade.php](../../resources/views/layouts/guest.blade.php)
- [resources/views/layouts/landing.blade.php](../../resources/views/layouts/landing.blade.php)
- [resources/views/layouts/status.blade.php](../../resources/views/layouts/status.blade.php)
- [resources/views/notifications/index.blade.php](../../resources/views/notifications/index.blade.php)
- [resources/views/offline.blade.php](../../resources/views/offline.blade.php)
- [resources/views/patrols/show.blade.php](../../resources/views/patrols/show.blade.php)
- [resources/views/ranger/home.blade.php](../../resources/views/ranger/home.blade.php)
- [resources/views/ranger/incidents/create.blade.php](../../resources/views/ranger/incidents/create.blade.php)
- [resources/views/ranger/incidents/index.blade.php](../../resources/views/ranger/incidents/index.blade.php)
- [resources/views/ranger/incidents/show.blade.php](../../resources/views/ranger/incidents/show.blade.php)
- [resources/views/ranger/patrols/index.blade.php](../../resources/views/ranger/patrols/index.blade.php)
- [resources/views/styleguide.blade.php](../../resources/views/styleguide.blade.php)
- [resources/views/sync/index.blade.php](../../resources/views/sync/index.blade.php)
- [resources/views/sync/show.blade.php](../../resources/views/sync/show.blade.php)
- [routes/web.php](../../routes/web.php)
- [vite.config.js](../../vite.config.js)

</details>
