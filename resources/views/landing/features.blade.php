<section id="fitur" class="fg-landing-section">
    <div class="fg-bound">
        <h2>Satu sistem untuk tiga peran</h2>
        @php
            $roles = [
                ['ranger', 'Ranger', 'Beranda Ranger dan status penyimpanan lokal', [
                    'Lihat tugas patroli, checkpoint, dan rute.',
                    'Catat observasi dan dugaan insiden dengan koordinat serta foto.',
                    'Simpan temuan saat offline dan pantau antrean sinkronisasi.',
                ]],
                ['pelapor', 'Pelapor', 'Riwayat laporan dan progres penanganan untuk warga', [
                    'Laporkan dugaan kejadian di kawasan hutan.',
                    'Kirim foto dan titik lokasi melalui GPS atau peta.',
                    'Lacak perkembangan laporan dan baca notifikasi.',
                ]],
                ['dasbor', 'Admin', 'Dasbor pengelola dengan statistik dan peta insiden', [
                    'Verifikasi laporan dan tugaskan Ranger.',
                    'Tinjau peta, kasus, serta laporan yang tergabung dalam cluster.',
                    'Pantau ringkasan berdasarkan periode dan ekspor laporan PDF.',
                ]],
            ];
        @endphp
        <div data-feature-tabs>
            <x-ui.tabs class="fg-feature-tabs" aria-label="Fitur per peran">
                @foreach ($roles as [$image, $role])
                    <a id="tab-{{ $image }}" href="#peran-{{ $image }}" data-feature-tab>{{ $role }}</a>
                @endforeach
            </x-ui.tabs>
            @foreach ($roles as [$image, $role, $alt, $items])
                <article id="peran-{{ $image }}" data-feature-panel class="fg-landing-split fg-feature-panel">
                    <div>
                        <h3>{{ $role }}</h3>
                        <ul class="fg-feature-list">
                            @foreach ($items as $item)
                                <li><x-ui.icon name="check" size="18" /> {{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <figure class="fg-feature-shot {{ $image !== 'dasbor' ? 'fg-feature-shot--mobile' : '' }}">
                        <img src="{{ asset('images/forestguard/'.$image.'.webp') }}" alt="{{ $alt }}"
                             width="{{ $image === 'dasbor' ? 1000 : 510 }}"
                             height="{{ ['dasbor' => 692, 'ranger' => 650, 'pelapor' => 660][$image] }}"
                             loading="lazy" decoding="async">
                    </figure>
                </article>
            @endforeach
        </div>
    </div>
</section>
