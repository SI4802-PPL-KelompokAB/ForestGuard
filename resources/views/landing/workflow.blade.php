<section id="cara-kerja" class="fg-landing-section fg-mist">
    <div class="fg-bound">
        <h2>Dari laporan sampai selesai</h2>
        <ol class="fg-workflow">
            @foreach ([
                ['file', 'Lapor', 'Dilaporkan', 'Warga atau Ranger mencatat dugaan kejadian beserta foto dan lokasi.'],
                ['shield', 'Verifikasi', 'Dalam verifikasi · Terverifikasi', 'Pengelola memeriksa bukti dan menentukan apakah laporan dapat ditindaklanjuti.'],
                ['users', 'Tugaskan', 'Ditugaskan', 'Pengelola menugaskan Ranger untuk menangani kasus yang sudah diverifikasi.'],
                ['compass', 'Investigasi', 'Investigasi atau respons · Pemantauan', 'Ranger menambahkan temuan lapangan dan perkembangan penanganan.'],
                ['check', 'Selesai', 'Terselesaikan', 'Pengelola menutup kasus ketika tindak lanjut selesai.'],
            ] as [$icon, $title, $status, $description])
                <li>
                    <span class="fg-step-icon"><x-ui.icon :name="$icon" size="20" /></span>
                    <h3>{{ $title }}</h3>
                    <span class="fg-step-status">{{ $status }}</span>
                    <p>{{ $description }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
