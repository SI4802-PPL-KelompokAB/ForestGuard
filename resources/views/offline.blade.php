<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#166534">
    <meta name="mobile-web-app-capable" content="yes">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    <title>Mode Offline - ForestGuard</title>
    @if (file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #1e293b; margin: 0; }
        .fg-offline-wrap { min-height: 100dvh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; }
        .fg-offline-card { width: 100%; max-width: 28rem; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 1rem; padding: 1.75rem; box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08); }
        .fg-badge { display: inline-flex; align-items: center; gap: 0.45rem; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 9999px; padding: 0.25rem 0.75rem; font-size: 0.75rem; font-weight: 700; }
        .fg-btn { display: inline-flex; align-items: center; justify-content: center; width: 100%; border-radius: 0.65rem; padding: 0.65rem 1rem; font-size: 0.875rem; font-weight: 600; text-decoration: none; cursor: pointer; border: 1px solid transparent; box-sizing: border-box; }
        .fg-btn-primary { background: #166534; color: #ffffff; }
        .fg-btn-secondary { background: #f1f8f3; color: #166534; border-color: #dcefe2; }
    </style>
</head>
<body>
    <main class="fg-offline-wrap">
        <div class="fg-offline-card">
            <span class="fg-badge">
                <span style="width:8px;height:8px;border-radius:9999px;background:#d97706;display:inline-block;"></span>
                Offline · Halaman Belum Tersimpan
            </span>
            <h1 style="margin: 1rem 0 0.5rem; font-size: 1.25rem; font-weight: 700; color: #0f3d22;">
                Koneksi Internet Tidak Tersedia
            </h1>
            <p style="margin: 0 0 1.25rem; font-size: 0.875rem; line-height: 1.5; color: #475569;">
                Halaman ini belum pernah dibuka saat online sehingga belum tersimpan di cache perangkat.
                Anda tetap dapat melanjutkan pencatatan lapangan melalui halaman Ranger yang sudah di-cache.
            </p>
            <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                <a href="/ranger/patroli" class="fg-btn fg-btn-primary">Buka Daftar Patroli</a>
                <a href="/ranger/laporan/buat" class="fg-btn fg-btn-secondary">Buat Laporan Insiden Offline</a>
                <a href="/ranger" class="fg-btn fg-btn-secondary">Kembali ke Beranda Ranger</a>
                <button type="button" onclick="window.location.reload()" class="fg-btn" style="background:#fff;border-color:#cbd5e1;color:#334155;">
                    Coba Muat Ulang
                </button>
            </div>
        </div>
    </main>
</body>
</html>
