<section class="fg-landing-section fg-mist" aria-labelledby="sdg">
    <div class="fg-bound">
        <h2 id="sdg">Selaras dengan SDG 15</h2>
        <ul class="fg-sdg">
            @foreach ([
                ['15.1', 'Ekosistem daratan', 'Mendukung pencatatan ancaman terhadap ekosistem hutan dan kawasan di sekitarnya.'],
                ['15.2', 'Pengelolaan hutan', 'Menyatukan data patroli dan laporan yang dapat digunakan pengelola kawasan.'],
                ['15.3', 'Degradasi lahan', 'Membantu mendokumentasikan lokasi dugaan degradasi untuk peninjauan.'],
                ['15.5', 'Keanekaragaman hayati', 'Memberi ruang untuk mencatat dugaan ancaman terhadap satwa liar dan habitatnya.'],
            ] as [$target, $title, $description])
                <li class="fg-landing-card">
                    <span class="fg-sdg-target">{{ $target }}</span>
                    <h3>{{ $title }}</h3>
                    <p>{{ $description }}</p>
                </li>
            @endforeach
        </ul>
        <a class="fg-source-link" href="https://sdgs.un.org/goals/goal15">Sumber target SDG 15, Perserikatan Bangsa-Bangsa</a>
    </div>
</section>
