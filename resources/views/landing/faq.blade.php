<section id="faq" class="fg-landing-section">
    <div class="fg-bound fg-landing-split fg-faq">
        <h2>Pertanyaan umum</h2>
        <div>
            @foreach ([
                ['Apakah ForestGuard menggantikan Ranger?', 'ForestGuard membantu Ranger mencatat temuan dan menerima penugasan. Pemeriksaan dan penanganan lapangan tetap dilakukan oleh petugas.'],
                ['Apakah setiap laporan pasti benar?', 'Laporan warga berstatus dugaan saat diterima. Pengelola memeriksa informasi dan bukti sebelum mengambil keputusan.'],
                ['Bisakah digunakan tanpa sinyal?', 'Ranger dapat mencatat temuan tanpa sinyal setelah menyiapkan data tugas di perangkat. Data tersimpan di antrean dan dikirim saat koneksi kembali.'],
                ['Siapa yang melihat identitas pelapor?', 'Pengelola yang berwenang dapat melihat informasi pelapor saat meninjau laporan. Landing page ini dapat diakses publik dan tidak menampilkan identitas pelapor.'],
                ['Apa cakupan wilayahnya?', 'ForestGuard dirancang untuk pemantauan kawasan hutan di Jawa Barat.'],
                ['Bisakah ForestGuard dipasang di ponsel?', 'Ranger dapat memasang ForestGuard sebagai aplikasi web (PWA) melalui menu pemasangan di peramban yang mendukung.'],
            ] as [$question, $answer])
                <details>
                    <summary>{{ $question }}<x-ui.icon name="plus" size="18" /></summary>
                    <p>{{ $answer }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
