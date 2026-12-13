<section class="fg-landing-section">
    <div class="fg-bound">
        <h2>Mengapa pengawasan hutan sulit</h2>
        <ul class="fg-problems">
            @foreach ([
                ['wifi-off', 'Sinyal terbatas', 'Koneksi di lokasi patroli tidak selalu tersedia saat temuan perlu dicatat.'],
                ['database', 'Data tersebar', 'Catatan patroli dan laporan yang tersimpan terpisah sulit ditelusuri bersama.'],
                ['camera', 'Bukti tidak seragam', 'Foto dan koordinat yang tidak lengkap menyulitkan verifikasi.'],
                ['cluster', 'Laporan ganda', 'Satu kejadian bisa dilaporkan beberapa kali dari titik yang berdekatan.'],
                ['clipboard', 'Status sulit dipantau', 'Pelapor dan petugas perlu tahu perkembangan dan siapa yang menindaklanjuti.'],
            ] as [$icon, $title, $description])
                <li class="fg-landing-card">
                    <x-ui.icon :name="$icon" size="24" />
                    <h3>{{ $title }}</h3>
                    <p>{{ $description }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
