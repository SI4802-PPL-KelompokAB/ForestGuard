# ForestGuard: Panduan Redesign UI dan Landing Page

Dokumen ini adalah acuan tunggal untuk agent yang mengerjakan desain. Baca seluruhnya sebelum menyentuh kode.

- **Produk:** ForestGuard, sistem patroli dan perlindungan hutan Jawa Barat (Laravel MVC, Blade, PWA offline-first, Leaflet, Chart.js).
- **Tiga peran:** Ranger (lapangan, mobile), Citizen (pelapor, mobile), Forest Manager/Admin (kantor, desktop).
- **Status:** aplikasi sudah sekitar 90% jadi. Tugas ini hanya lapisan **presentasi** (tampilan) ditambah satu halaman baru (landing page).

---

## 0. Aturan yang tidak boleh dilanggar

1. **Jangan ubah logika backend:** route, controller, model, migration, validasi, policy, dan nama field form tidak disentuh. Boleh menambah satu route publik `/` untuk landing page.
2. **Jangan merusak selector Laravel Dusk.** Sebelum mengganti markup, cari `dusk=`, `id=`, `name=`, dan teks tombol yang dipakai di `tests/Browser`. Pertahankan selector itu atau perbarui testnya bersamaan.
3. **Fitur offline harus tetap jalan:** service worker, IndexedDB, antrean sinkronisasi, Synchronization Center. Aset baru (font, ikon, gambar) harus masuk daftar cache PWA atau tidak bergantung pada jaringan untuk layar yang dipakai offline.
4. **Jangan mengarang konten.** Dilarang membuat testimoni, logo mitra, angka pengguna, atau harga palsu. Angka yang boleh dipakai hanya yang ada di proposal (lihat bagian 9). Selain itu, pakai placeholder yang jelas bertanda `[ISI]`.
5. **Semua teks antarmuka berbahasa Indonesia.** Istilah teknis yang sudah baku (dashboard, cluster, checkpoint, offline) boleh tetap.
6. **Laporan adalah dugaan (suspected).** Jangan membuat tampilan yang menuduh pihak mana pun. Gunakan label seperti "Dugaan penebangan liar", bukan "Pelaku penebangan".

---

## 1. Arah desain

**Nama gaya:** *Papan penunjuk jagawana* (ranger signboard) dalam kemasan SaaS modern.

Rasanya seperti peralatan profesional yang dipakai di hutan: tegas, jelas terbaca di bawah matahari, tapi rapi dan tenang seperti aplikasi SaaS yang matang. **Bukan** template admin putih-abu-abu.

**Tiga ciri khas yang harus konsisten di seluruh halaman:**

1. **Hijau pinus gelap + oranye sinyal.** Pinus adalah warna dominan. Oranye hanya untuk hal yang butuh perhatian (badge notifikasi, KPI kritis, tombol aksi utama di halaman tertentu, fokus).
2. **Tipografi tiga suara.** Judul kondensed (seperti papan petunjuk), isi sans netral, koordinat dan kode dalam monospace.
3. **Motif kontur topografi.** Garis kontur tipis sebagai tekstur latar di hero, banner halaman, empty state, dan peta. Ini satu-satunya motif dekoratif. Jangan menambah motif lain.

**Hal yang sengaja dihindari:** gradien ungu/biru, glassmorphism berlebihan, ilustrasi orang 3D generik, bayangan tebal, kartu putih berbingkai abu di atas latar abu, ikon dengan berbagai gaya, emoji sebagai ikon.

**Referensi visual (rasa, bukan salinan):**
- Struktur dan kedisiplinan ala Linear dan Vercel (kepadatan informasi, hierarki, kerapian).
- Palet bumi dan hijau dari situs konservasi/biophilic. Contoh: [kumpulan situs alam di HubSpot](https://blog.hubspot.com/website/natural-websites), [contoh desain situs lingkungan di Subframe](https://www.subframe.com/tips/environmental-website-design-examples), [Wilder Conservation (demo)](https://contra.com/p/QccB6R7R-wilder-conservation-is-a-demo).
- Pola dashboard SaaS 2026: [925 Studios](https://925studios.co/blog/saas-dashboard-design-examples-2026), [Muzli](https://www.muz.li/blog/best-dashboard-design-examples-inspirations-for-2026), [AdminLTE](https://adminlte.io/blog/saas-dashboard-design-examples/).
- Struktur landing page SaaS: [DEV Community](https://dev.to/vuleolabs/the-perfect-saas-landing-page-structure-that-converts-users-2g2o).

Prinsip yang diambil dari referensi di atas dan dipakai di sini:
- Warna dipakai untuk **status**, bukan dekorasi. Mayoritas antarmuka tetap netral-hijau, warna jenuh hanya untuk makna.
- Tampilan awal dashboard memuat sekitar **5 sampai 9 elemen**. Sisanya lewat tab, filter, atau drill-down.
- Metrik utama di kiri atas dan lebih besar daripada metrik pendukung.
- Dark mode dibuat serius, bukan sekadar membalik warna: satu aksen, permukaan bertingkat, hindari hitam pekat.
- Line chart untuk tren, bar untuk membandingkan kategori, donut hanya untuk 3 segmen atau kurang. Dilarang pie banyak irisan, chart 3D, dan dual-axis.

---

## 2. Sumber kebenaran visual: prototype HTML

Prototype yang disukai pengguna ada di berkas `p1-head.html` sampai `p7-actions.html` (gabungan menjadi `index.html`). **Token warna, font, dan komponen di dokumen ini diambil darinya.** Jika ada keraguan, prototype menang. Taruh salinannya di `docs/design/prototype/` pada repo agar bisa dilihat selama bekerja.

Yang sudah bagus dan **dipertahankan**: sidebar hijau gelap, judul kondensed, kode/koordinat mono, kartu bertingkat, pill status, peta skematik dengan kontur, mode gelap, tab bawah di layar sempit.

Yang **dinaikkan** dibanding prototype (karena sekarang jadi produk, bukan mockup):
- Hero banner di setiap halaman utama (kontur, salam, ringkasan satu kalimat).
- Layering permukaan yang lebih kaya, supaya tidak monoton.
- Landing page publik.
- Skeleton loading, empty state ber-ilustrasi, transisi halus.
- Peta Leaflet bergaya sesuai tema (bukan tile default yang kontras sendiri).

---

## 3. Design tokens

### 3.1 Warna (salin persis; ini dari prototype)

```css
:root{
  /* netral hijau (bukan abu murni) */
  --bg:#EDF1EC;        /* latar halaman */
  --surface:#FAFBF9;   /* kartu */
  --raised:#FFFFFF;    /* input, elemen terangkat */
  --ink:#13241B;       /* teks utama */
  --ink2:#52665A;      /* teks sekunder */
  --line:#D3DCD3;      /* garis */
  --line2:#E4EAE3;     /* garis halus */

  /* identitas */
  --pine:#1F5138;      /* primer */
  --on-pine:#F2F8F3;
  --pine-soft:#DCEBE1; /* latar lembut primer */
  --signal:#E4570C;    /* oranye sinyal: perhatian */
  --on-signal:#FFFFFF;

  /* semantik */
  --ok:#2E7D4F; --warn:#A8730F; --bad:#C0392B; --info:#2A66B0; --violet:#6D4FB3;

  /* sidebar */
  --side:#10241A; --side-ink:#CFE0D4; --side-line:#24402F; --moss:#7FD3A5;

  /* peta */
  --contour:#BFCDC0; --water:#A6CADC; --area:#DDE8DB;

  /* tipe insiden (konsisten di badge, pin, legend, chart) */
  --t-fire:#D9480F;  /* kebakaran hutan */
  --t-log:#8A5A2B;   /* dugaan illegal logging */
  --t-wild:#7A4FB5;  /* ancaman satwa liar */
  --t-deg:#A67C00;   /* degradasi lahan */
  --t-enc:#0B7285;   /* perambahan */
  --t-dmg:#5C6B73;   /* kerusakan lingkungan */
}
```

**Tambahan untuk redesign** (nama baru, jangan menimpa yang di atas):

```css
:root{
  --mist:#E3ECE3;        /* latar section berselang-seling di landing */
  --pine-deep:#0F2A1D;   /* latar hero/CTA gelap */
  --glow:rgba(228,87,12,.14); /* cahaya oranye sangat tipis di hero gelap */
  --shadow-1:0 1px 2px rgba(19,36,27,.06),0 1px 1px rgba(19,36,27,.04);
  --shadow-2:0 8px 24px -8px rgba(19,36,27,.18),0 2px 6px rgba(19,36,27,.06);
  --radius-s:8px; --radius-m:12px; --radius-l:20px;
}
```

**Mode gelap** sudah didefinisikan di prototype (`--bg:#0C1511`, `--surface:#121D17`, `--raised:#17251D`, `--pine:#58B98A`, `--signal:#FF8B4A`, dst). Pakai nilai itu apa adanya. Mode gelap mengikuti `prefers-color-scheme` dan bisa dipaksa lewat `data-theme="dark|light"` serta sebuah toggle di header.

### 3.2 Aturan pemakaian warna (supaya tidak "putih-abu")

| Elemen | Warna |
|---|---|
| Latar halaman | `--bg` (hijau sangat pucat), bukan putih |
| Kartu | `--surface`, border `--line`, tanpa bayangan di dalam app (bayangan hanya untuk elemen melayang: drawer, dropdown, toast) |
| Hero banner halaman | `--pine` solid + kontur `--moss` opasitas 8–12%, teks `--on-pine` |
| Sidebar | `--side` solid |
| Aksi primer | `--pine` |
| Aksi "buat sekarang" yang paling penting satu per layar | `--signal` (maksimal satu per layar) |
| KPI kritis (kasus aktif risiko tinggi) | border dan angka `--signal` |
| Badge tipe insiden | warna `--t-*` sebagai latar ikon |

Satu halaman boleh memuat paling banyak **satu** area `--pine` besar (hero), **satu** aksen `--signal` dominan, dan sisanya netral-hijau. Itu yang membuat tampilan punya fokus tanpa membosankan.

### 3.3 Tipografi

```css
--f-d:'Barlow Condensed','Arial Narrow',sans-serif;   /* judul, angka besar */
--f-b:'Public Sans',system-ui,sans-serif;             /* isi, UI */
--f-m:'IBM Plex Mono',ui-monospace,monospace;         /* koordinat, kode, tanggal teknis */
```

| Peran | Font | Ukuran/berat |
|---|---|---|
| Hero landing | Barlow Condensed | 56–72px desktop, 38–44px mobile, 600–700, `text-wrap:balance` |
| Judul halaman app | Barlow Condensed | 34px (28px mobile), 600 |
| Judul section | Barlow Condensed | 21–28px, 600 |
| Angka KPI | Barlow Condensed | 40px, 600, `tabular-nums` |
| Isi | Public Sans | 14px/1.5 di app, 16–18px di landing |
| Label tabel | Public Sans | 11px, 600, uppercase, letter-spacing .07em |
| Koordinat, kode laporan, UUID, waktu sinkron | IBM Plex Mono | 12px |

- Font diambil dari Google Fonts di prototype. Untuk produksi dan **offline**, host sendiri (`woff2`, subset latin) dan masukkan ke cache service worker.
- Jangan memakai font lain. Jangan mencampur berat di luar tabel ini.

### 3.4 Spasi, radius, bayangan, gerak

- Skala spasi 4px: 4, 8, 12, 16, 24, 32, 48, 64, 96.
- Radius: kontrol 8px, kartu 12px, banner/hero panel 20px, pill 999px.
- Bayangan: hanya `--shadow-2` untuk elemen melayang. Kartu app cukup border.
- Gerak: 150–200ms `ease-out`. Hover kartu naik 1px dan border berubah, tidak lebih. Hormati `prefers-reduced-motion` (matikan animasi non-esensial).
- Fokus: `outline:2px solid var(--signal); outline-offset:2px` pada semua elemen interaktif.

### 3.5 Ikon dan ilustrasi

- Satu set ikon saja: **Lucide** (SVG inline, stroke 1.75, ukuran 16/20/24). Warna mengikuti `currentColor`.
- Ilustrasi: SVG kontur topografi dan siluet pohon (seperti `photoTile` di prototype). Bukan stok foto orang.
- Foto bukti pengguna tampil apa adanya dengan border `--line` dan radius 8px.

---

## 4. Komponen (daftar yang harus ada, sebagai Blade component atau partial)

Buat folder `resources/views/components/ui/` dan gunakan ulang di semua halaman.

| Komponen | Spesifikasi singkat |
|---|---|
| `app-shell` | Grid `232px | 1fr`. Sidebar `--side`, brand kondensed, nav dengan indikator aktif (latar `--moss` 18%), badge `--signal` untuk notifikasi. Di ≤860px sidebar menjadi tab bawah tetap. Terdapat blok pengguna di bawah sidebar. |
| `page-header` | Judul kondensed + subjudul + area aksi di kanan. Opsional `hero` (banner pinus dengan kontur, salam, satu kalimat ringkasan, dua tombol). |
| `card` | `--surface`, border, radius 12, padding 16. Varian `card--hot` (border signal). |
| `kpi` | Angka besar kondensed, label kecil, sparkline opsional, delta opsional. Varian `hot`. |
| `btn` | `pri` (pinus), `sig` (oranye), default (outline), `bad`, ukuran `sm/md/lg`. Min tinggi 40px (46px untuk mobile Ranger/Citizen). |
| `pill` | Titik warna + teks, latar 15% dari warna. Untuk status kasus dan sinkronisasi. |
| `type-badge` | Kotak 34px berwarna `--t-*` dengan inisial mono. |
| `table` | Header uppercase kecil, baris hover tipis hijau, kolom angka rata kanan, header lengket, baris dapat diklik. Di mobile berubah menjadi daftar kartu (`rc`). |
| `stepper` | Alur status kasus: Reported → Under Verification → Verified → Assigned → Investigation/Response → Monitoring → Resolved. Ada varian Rejected. Segmen terisi pinus, langkah aktif bercincin oranye. |
| `filter-bar` | Chip filter (pill), dropdown periode, dropdown cluster, tombol reset. |
| `tabs` | Garis bawah oranye untuk tab aktif. |
| `drawer` | Panel dari kanan (bawah di mobile), bayangan `--shadow-2`, tombol tutup, fokus terkunci. |
| `toast` | Pojok bawah, status warna, hilang otomatis 3,2 detik. |
| `empty-state` | Kontur SVG + satu kalimat + satu tombol. Dilarang hanya teks "Tidak ada data". |
| `skeleton` | Blok abu-hijau berdenyut pelan untuk daftar, kartu, dan tabel saat memuat. |
| `sync-chip` | Indikator Online/Offline dan jumlah antrean. Offline memakai border `--signal`. |
| `map-card` | Pembungkus peta dengan legend tipe insiden, kontrol layer, dan tombol layar penuh. |
| `form-field` | Label 12.5px 600, input 42px, pesan galat merah di bawah. |
| `location-picker` | Lihat bagian 6.4. |

---

## 5. Pola layout per peran

### 5.1 Admin (desktop dulu)
- Sidebar penuh. Header halaman dengan **filter periode** global (tahun, bulan) dan dropdown **cluster**, tanpa opsi "Semua". Default tahun berjalan.
- Dashboard: baris KPI (patroli selesai, insiden tercatat, kasus aktif, kasus selesai, menunggu verifikasi, cluster aktif) → peta dengan cluster dan heatmap berdampingan dengan daftar "perlu tindakan" → bar insiden per kategori, tren mingguan/bulanan → area berisiko tinggi.
- Maksimal 9 elemen di layar pertama. Sisanya di bawah lipatan atau tab.

### 5.2 Ranger (mobile dulu)
- Tab bawah (Beranda, Patroli, Kasus, Peta, Sync). Kartu besar dengan target sentuh ≥44px.
- Layar Beranda: status online/offline dan antrean sinkronisasi di paling atas, patroli aktif sebagai kartu hero (`--pine`) dengan tombol Mulai/Akhiri yang besar, lalu tugas dan kasus.
- Kontras tinggi, terbaca di bawah sinar matahari. Hindari teks `--ink2` untuk informasi penting.

### 5.3 Citizen (mobile dulu)
- Sederhana: satu tombol dominan `--signal` "Laporkan kejadian", daftar laporan saya dengan stepper status ringkas, notifikasi.
- Tidak menampilkan detail internal investigasi.

---

## 6. Spesifikasi halaman aplikasi

Urutan pengerjaan yang disarankan, dari yang paling terlihat.

1. **Login dan registrasi.** Dua panel: kiri pinus gelap dengan kontur, brand, satu kalimat nilai; kanan formulir di atas `--surface`. Mobile: satu kolom dengan header pinus pendek. Tautan "Kembali ke beranda".
2. **Dashboard Admin, Ranger, Citizen** sesuai bagian 5.
3. **Daftar kasus dan detail kasus.** Detail kasus: stepper di atas, dua kolom (info + foto bukti, riwayat status), panel aksi Admin/Ranger di kanan. Kasus yang tergabung dalam cluster menampilkan chip cluster dan daftar laporan di dalamnya.
4. **Form laporan insiden dan form observasi** dengan `location-picker` (6.4).
5. **Peta GIS.** Lihat 6.5.
6. **Halaman cluster (Admin).** Daftar cluster dengan jumlah laporan, titik pusat (mono), risiko, status. Detail cluster: peta kecil dengan pin anggota, daftar laporan, aksi gabung/pisah/pindah. Aksi memakai konfirmasi drawer.
7. **Patroli** (daftar, detail, rute), **Synchronization Center**, **master data**, **pengguna**, **ekspor**.
8. **Halaman error dan 404** bertema kontur.

### 6.4 `location-picker` (fitur baru yang wajib tertata baik)
- Dua cara memilih lokasi, berdampingan sebagai segmented control: **"Gunakan GPS"** dan **"Pilih di peta"**.
- Peta Leaflet dengan marker yang bisa digeser dan diklik. Bidik (crosshair) di tengah pada mobile.
- Dua field koordinat (lat/lng) bertulisan mono, bisa diedit manual, dengan validasi.
- Batas wilayah ditampilkan di peta sebagai garis putus-putus. Jika titik di luar wilayah cakupan, tampilkan peringatan `--bad` di bawah peta.
- Saat offline: peta mungkin tidak termuat. Tampilkan kartu "Peta tidak tersedia offline" dan pertahankan GPS serta input manual.

### 6.5 Peta GIS dan cluster
- Tema peta menyatu dengan aplikasi: tile OSM dengan penyesuaian lembut lewat CSS (`.leaflet-tile-pane{filter:saturate(.7) hue-rotate(...)}` atau tile berwarna hijau pucat). Mode gelap memakai filter invert + brightness yang sudah diuji supaya terbaca.
- **Cluster marker:** lingkaran bernomor, ukuran sebanding jumlah. Warna mengikuti risiko tertinggi di dalamnya (tipe warna `--t-*` bila seragam, `--signal` bila ada risiko tinggi). Klik membuka drawer cluster.
- **Pin tunggal:** bulatan `--t-*` dengan inisial mono. Kasus selesai redup.
- **Heatmap:** gradien `--signal` transparan, toggle layer di `map-card`.
- Legend, kontrol layer (rute, checkpoint, insiden, peta risiko, cluster), dan dropdown cluster di sudut kiri atas.

### 6.6 Chart (Chart.js)
- Satu tema untuk semua chart: font Public Sans 12px, grid `--line2`, tanpa bingkai, warna seri dari `--pine` dan `--t-*`. Tooltip memakai latar `--ink`.
- Tren memakai line, kategori memakai bar horizontal, komposisi memakai donut hanya untuk ≤3 segmen.

---

## 7. Landing page (halaman publik baru di `/`)

**Tujuan:** menjelaskan ForestGuard dalam 10 detik, membuktikan bahwa ini sistem yang nyata, dan mengarahkan ke dua tindakan: **Masuk** (Ranger/Admin) dan **Laporkan kejadian** (Citizen).

**Perilaku:** pengunjung yang sudah login diarahkan ke dasbor sesuai perannya. Landing satu halaman dengan jangkar (`#cara-kerja`, `#fitur`, `#offline`, `#faq`). Navbar lengket.

Urutan section (mengikuti struktur SaaS yang umum, disesuaikan agar jujur untuk proyek ini):

| # | Section | Isi |
|---|---|---|
| 1 | **Navbar** | Logo, tautan Cara kerja / Fitur / Offline / FAQ, tombol **Masuk** (outline) dan **Daftar sebagai pelapor** (pinus). Toggle tema. |
| 2 | **Hero** (latar `--pine-deep`, kontur, `--glow`) | Judul kondensed besar: **"Dari laporan di lapangan ke keputusan pengelola, tanpa menunggu sinyal."** Subjudul: "ForestGuard menyatukan patroli, pelaporan, verifikasi, dan pemantauan kawasan hutan Jawa Barat dalam satu alur kerja." Dua CTA: **Masuk ke Dasbor** (sinyal), **Lihat cara kerja** (outline). Di kanan atau di bawah: **pratinjau produk** (mockup dashboard dan peta dalam bingkai perangkat, dibuat dari tangkapan layar asli yang sudah di-redesign). |
| 3 | **Strip konteks** | Tiga angka dari proposal (lihat bagian 9) dengan sumber kecil di bawahnya. Bukan logo mitra. |
| 4 | **Masalah** | "Mengapa pengawasan hutan sulit": lima kendala dari proposal sebagai kartu ikon (konektivitas, data tersebar, bukti tidak seragam, laporan ganda, status tak terpantau). |
| 5 | **Cara kerja** | Stepper 5 langkah: Lapor → Verifikasi → Tugaskan → Investigasi → Selesai, dengan status kasus tertulis. Satu kalimat per langkah. |
| 6 | **Fitur per peran** | Tab: Ranger / Citizen / Admin. Tiap tab: tiga sampai lima poin dan satu tangkapan layar. |
| 7 | **Sorotan Offline-first** | Penjelasan bergambar: catat di lapangan → antre di perangkat → sinkron otomatis, dengan Synchronization Center (pending/synced/failed). Ini pembeda utama; beri ruang lebih. |
| 8 | **Sorotan Peta dan Cluster** | Gambar peta dengan cluster dan heatmap. Teks: laporan berdekatan dikelompokkan otomatis dan ditangani sebagai satu kasus; dashboard per periode. |
| 9 | **Selaras dengan SDG 15** | Kartu target 15.1, 15.2, 15.3, 15.5 dengan satu kalimat tiap target. |
| 10 | **Batas yang jujur** | "ForestGuard tidak menghentikan penebangan liar. Sistem ini mendukung pemantauan, pelaporan, verifikasi, dan keputusan oleh pihak berwenang." Laporan warga diperlakukan sebagai dugaan sampai diverifikasi. Ini membangun kepercayaan. |
| 11 | **Tentang proyek** | Pengganti testimoni: proyek PPL, enam anggota tim, metode Scrum dua sprint. Nama dan peran dari proposal. |
| 12 | **FAQ** | Akordeon: apakah menggantikan ranger? apakah laporan pasti benar? bisa dipakai tanpa sinyal? siapa yang melihat identitas pelapor? cakupan wilayah? bisa dipasang di ponsel (PWA)? |
| 13 | **CTA akhir** (latar `--pine-deep`) | "Lihat sendiri alurnya." Tombol Masuk dan Daftar. |
| 14 | **Footer** | Brand, tautan, catatan SDG 15, tahun, nama proyek. |

**Tidak ada:** bagian harga, testimoni, atau logo pelanggan.

**Detail visual landing:**
- Latar bergantian: `--bg` ↔ `--mist`, dengan hero dan CTA akhir gelap (sandwich).
- Lebar konten maksimum 1200px, gutter 24px (16px mobile).
- Kartu di landing boleh memakai `--shadow-1` dan radius 20px agar terasa lebih "marketing" dibanding di dalam app.
- Hero: kontur SVG besar di belakang, cahaya `--glow` di sudut kanan atas, pratinjau produk sedikit miring atau terpotong di tepi (tanpa efek 3D berlebihan).
- Animasi masuk halus (fade + naik 8px) saat scroll, dimatikan bila `prefers-reduced-motion`.
- Performa: gambar `webp`, `loading="lazy"` di bawah lipatan, tanpa pustaka animasi berat.
- SEO dasar: `<title>`, meta description, Open Graph, satu `<h1>`, `lang="id"`.

---

## 8. Aksesibilitas dan responsif

- Kontras teks minimal WCAG AA (4.5:1) di mode terang dan gelap. Periksa `--ink2` di atas `--bg` dan `--surface`.
- Jangan mengandalkan warna saja untuk status: pill selalu memuat teks.
- Semua elemen interaktif dapat dijangkau keyboard, urutan tab logis, drawer mengunci fokus.
- Target sentuh ≥40px (≥44px untuk Ranger/Citizen).
- Breakpoint wajib diuji: **360, 768, 1280, 1536px**. Tidak ada scroll horizontal pada halaman.
- Gambar bermakna punya `alt`. Peta punya `aria-label` dan alternatif daftar.

---

## 9. Fakta yang boleh dipakai di landing (dari proposal)

Verifikasi ulang ke subbab 1.1 proposal sebelum menayangkan, dan tampilkan sumbernya dengan huruf kecil.

- Kawasan hutan Jawa Barat sekitar **817 ribu hektare, sekitar 23%** dari luas daratan provinsi (Kemenhut melalui Satumedia, 2026).
- Hutan alam Jawa Barat sekitar **180 ribu hektare, sekitar 5%** dari luas daratan pada 2020 (Global Nature Watch).
- Periode 2021–2025 provinsi ini kehilangan sekitar **2,1 ribu hektare** tutupan pohon di hutan alam (Global Nature Watch).
- Rincian BPS 2019: kawasan hutan 776.830,83 hektare.

Boleh juga memakai fakta produk: 3 peran, 23 kebutuhan fungsional, mode offline, Synchronization Center, cluster otomatis. Jangan menambah klaim lain.

---

## 10. Teknis implementasi

1. **Audit dulu.** Buka `package.json`, `tailwind.config.js` atau konfigurasi Bootstrap, `resources/views/layouts/*`, dan struktur `resources/css`. Catat framework CSS yang dipakai (Tailwind atau Bootstrap) dan ikuti, jangan menambah yang lain.
2. **Token ke kode.** Letakkan variabel CSS di `resources/css/tokens.css` dan petakan ke konfigurasi framework (Tailwind: `theme.extend.colors` dan `fontFamily` yang merujuk `var(--...)`). Komponen memakai token, tidak memakai hex langsung.
3. **Layout baru.** `layouts/app.blade.php` (shell), `layouts/guest.blade.php` (login/registrasi), `layouts/landing.blade.php` (publik).
4. **Landing.** `resources/views/landing.blade.php` plus partial per section di `resources/views/landing/`. Route publik `/` yang mengarahkan pengguna yang sudah login.
5. **Mode gelap.** Toggle menyimpan pilihan di `localStorage` (bungkus try/catch) dan menerapkan `data-theme` sebelum render untuk mencegah kilatan.
6. **Aset.** Font self-hosted, ikon Lucide inline, SVG kontur dibuat sebagai komponen Blade yang bisa dipakai ulang (`<x-ui.contour />`).
7. **PWA.** Tambahkan aset baru ke daftar precache service worker dan naikkan versi cache.
8. **Jangan menyalin HTML prototype mentah ke Blade.** Prototype memakai JavaScript client-side untuk data contoh. Ambil hanya CSS, struktur komponen, dan proporsi, lalu hubungkan dengan data nyata dari Laravel.

---

## 11. Rencana kerja dan Definition of Done

**Fase**

| Fase | Pekerjaan | Keluaran |
|---|---|---|
| 0 | Audit repo, ambil tangkapan layar semua halaman sebagai "sebelum", daftar selector Dusk | `docs/design/audit.md` |
| 1 | Token, font, layout shell, komponen dasar | Halaman contoh `/_styleguide` (hanya untuk lingkungan lokal) |
| 2 | Login/registrasi dan tiga dashboard | Tangkapan layar "sesudah" |
| 3 | Kasus, laporan dengan `location-picker`, peta dan cluster, patroli, sync | Halaman utama selesai |
| 4 | Landing page | `/` berfungsi, responsif |
| 5 | Master data, pengguna, ekspor, halaman error, mode gelap lengkap | Semua halaman selesai |
| 6 | QA | Lihat daftar di bawah |

**Selesai bila:**
- [ ] Semua halaman memakai token dan komponen yang sama, tidak ada hex tersebar.
- [ ] Tidak tampil "putih-abu polos": setiap halaman utama punya hero atau header berwarna pinus dan satu aksen sinyal.
- [ ] Semua tes Laravel Dusk yang sebelumnya lulus tetap lulus.
- [ ] Mode offline Ranger masih bekerja (buat laporan offline, lihat antrean, sinkron).
- [ ] Mode terang dan gelap sama-sama terbaca (AA).
- [ ] Diuji di 360, 768, 1280, 1536px tanpa scroll horizontal.
- [ ] Lighthouse: Accessibility ≥ 95, Performance landing ≥ 85 (mobile).
- [ ] Landing memuat 14 section pada bagian 7 tanpa konten fiktif.
- [ ] Tidak ada perubahan pada route, controller, model, atau migration (kecuali route `/`).
- [ ] Tangkapan layar sebelum dan sesudah untuk setiap halaman utama dilampirkan.

---

## 12. Yang harus dilaporkan agent di akhir

1. Daftar berkas yang diubah atau ditambah.
2. Tangkapan layar sebelum/sesudah.
3. Hasil Dusk dan Lighthouse.
4. Keputusan desain yang menyimpang dari dokumen ini beserta alasannya.
5. Hal yang belum bisa dikerjakan (misalnya data yang belum ada) dan konten `[ISI]` yang menunggu pengguna.
