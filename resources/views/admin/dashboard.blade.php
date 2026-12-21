@extends('layouts.app')

@section('title', 'Dasbor')

@section('content')
<div class="space-y-6">

    <x-ui.page-header title="Dasbor Pemantauan" :subtitle="'Halo, '.auth()->user()->name.'. Pantau laporan dan tentukan prioritas penanganan.'">
        <x-slot:actions>
        {{-- ## [PBI-29] Form Filter Periode (Tahun & Bulan) dan Dropdown Cluster --}}
        {{-- Filter Periode --}}
        <form method="GET" action="{{ route('admin.dashboard') }}" class="fg-filter fg-dashboard-filters" id="filter-form" aria-label="Filter periode dasbor">
            @if ($clustersAda)
                <a href="{{ route('admin.incident-clusters.index') }}"
                   class="fg-btn fg-btn--inverse">
                    Lihat cluster insiden
                </a>
            @endif
            <select name="year" id="year" aria-label="Tahun"
                onchange="document.getElementById('filter-form').submit()"
                class="rounded-lg border-slate-300 text-sm text-slate-700 py-1.5 px-3 focus:ring-forest-500 focus:border-forest-500">
                @foreach ($tahunTersedia as $t)
                    <option value="{{ $t }}" @selected($t === $year)>{{ $t }}</option>
                @endforeach
            </select>

            <select name="month" id="month" aria-label="Bulan"
                onchange="document.getElementById('filter-form').submit()"
                class="rounded-lg border-slate-300 text-sm text-slate-700 py-1.5 px-3 focus:ring-forest-500 focus:border-forest-500">
                @foreach (range(1, 12) as $m)
                    <option value="{{ $m }}" @selected($m === $month)>
                        {{ \Carbon\Carbon::create()->month($m)->locale('id')->isoFormat('MMMM') }}
                    </option>
                @endforeach
            </select>

            @if ($clustersAda && $clusters->isNotEmpty())
                <select name="cluster_id" id="cluster_id" aria-label="Cluster insiden"
                    onchange="document.getElementById('filter-form').submit()"
                    class="rounded-lg border-slate-300 text-sm text-slate-700 py-1.5 px-3 focus:ring-forest-500 focus:border-forest-500">
                    <option value="">Pilih cluster</option>
                    @foreach ($clusters as $cl)
                        <option value="{{ $cl->id }}" @selected($cl->id === $clusterId)>
                            Cluster {{ $cl->id }} ({{ $cl->report_count }} laporan)
                        </option>
                    @endforeach
                </select>
            @endif
        </form>
        </x-slot:actions>
    </x-ui.page-header>

    <section data-dashboard-kpi-summary class="fg-dashboard-kpis" aria-label="Ringkasan eksekutif">
        <x-ui.kpi data-kpi="kasus-aktif" label="Kasus aktif" :value="$kasusAktif" hot />
        <x-ui.kpi data-kpi="patroli-selesai" label="Patroli selesai" :value="$patroliSelesai" />
        <x-ui.kpi data-kpi="insiden-tercatat" label="Insiden tercatat" :value="$insidenTercatat" />
        <x-ui.kpi data-kpi="kasus-selesai" label="Kasus selesai" :value="$kasusSelesai" />
        <x-ui.kpi data-kpi="menunggu-verifikasi" label="Menunggu verifikasi" :value="$menungguVerifikasi" />
        @if ($clustersAda)
            <x-ui.kpi label="Cluster aktif" :value="$clusters->count()" />
        @endif
    </section>

    <div class="fg-dashboard-map-row">
        <x-ui.map-card label="Peta Sebaran Insiden">
            <div id="dashboard-map" class="fg-dashboard-map" aria-label="Lokasi insiden hutan Jawa Barat"></div>
            <details class="mt-3">
                <summary>Daftar insiden pada peta</summary>
                <ul class="mt-2 space-y-1">
                    @forelse ($poinPetaJson as $point)
                        <li><span class="font-mono">{{ $point['code'] }}</span> · {{ $point['type'] }} · {{ $point['lat'] }}, {{ $point['lng'] }}</li>
                    @empty
                        <li>Belum ada titik insiden untuk periode ini.</li>
                    @endforelse
                </ul>
            </details>
        </x-ui.map-card>
        <x-card data-action-needed>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-slate-800">Perlu tindakan</h2>
                <span class="text-xs text-slate-500">Menunggu verifikasi</span>
            </div>
            @if ($perluTindakan->isEmpty())
                <p class="text-sm text-slate-500 text-center py-6">Semua laporan telah ditangani</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($perluTindakan as $incident)
                        <li class="py-2.5">
                            <a href="{{ route('admin.incidents.show', $incident) }}"
                               class="flex items-center justify-between gap-3 rounded-md px-2 py-1 -mx-2 hover:bg-slate-50 transition">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-forest-700 truncate">
                                        {{ $incident->code }} — {{ $incident->incidentType?->name ?? 'Insiden' }}
                                    </p>
                                    <p class="text-xs text-slate-500 truncate">
                                        {{ $incident->forestArea?->name ?? 'Kawasan Hutan' }}
                                        • {{ $incident->created_at?->format('d M Y H:i') ?? '-' }}
                                    </p>
                                </div>
                                <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                    {{ $incident->caseStatus?->name ?? 'Reported' }}
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>

    {{-- Grafik Ringkasan (PBI-23) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-slate-800">Insiden per kategori</h2>
                <span class="text-xs text-slate-500">Total keseluruhan</span>
            </div>
            @if ($kategoriKeseluruhan->isEmpty())
                <p class="text-sm text-slate-500 text-center py-10">Belum ada data insiden per kategori.</p>
            @else
                <div class="fg-chart">
                    <canvas id="insiden-kategori-chart" aria-label="Grafik insiden per kategori" role="img" class="w-full" height="220"></canvas>
                </div>
            @endif
        </x-card>

        <x-card>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-slate-800">Laporan masuk 7 hari</h2>
                <span class="text-xs text-slate-500">Tren harian terakhir</span>
            </div>
            <div class="fg-chart">
                <canvas id="laporan-7hari-chart" aria-label="Grafik tren laporan tujuh hari" role="img" class="w-full" height="220"></canvas>
            </div>
        </x-card>
    </div>

    {{-- Prioritas & Antrean Tindakan (PBI-23) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card data-high-risk-areas>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-slate-800">Area berisiko tinggi</h2>
                <span class="text-xs text-slate-500">Berdasarkan insiden aktif</span>
            </div>
            @if ($prioritasPatroliArea)
                <div class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900">
                    Prioritas patroli berikutnya: {{ $prioritasPatroliArea }}
                </div>
            @endif
            @if ($areaBerisikoTinggi->isEmpty())
                <p class="text-sm text-slate-500 text-center py-6">Tidak ada kawasan dengan insiden aktif berisiko saat ini.</p>
            @else
                <ul class="divide-y divide-slate-100">
                    @foreach ($areaBerisikoTinggi as $index => $area)
                        <li class="py-2.5 flex items-center justify-between gap-3 text-sm" data-risk-rank="{{ $index + 1 }}">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800 truncate">
                                    {{ $index + 1 }}. {{ $area['name'] }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ $area['active_count'] }} kasus aktif
                                </p>
                            </div>
                            <span class="shrink-0 rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-bold text-rose-700">
                                Skor {{ $area['risk_score'] }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>


    </div>

    {{-- ## [PBI-29] 4 Kartu Metrik Periode: Total Insiden, Diproses, Selesai, dan Ditolak --}}
    {{-- Widget Metrik Periode (PBI-29) --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-card class="text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Insiden</p>
            <p class="mt-1 text-3xl font-bold text-slate-900">{{ $totalInsiden }}</p>
        </x-card>
        <x-card class="text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Diproses</p>
            <p class="mt-1 text-3xl font-bold text-blue-700">{{ $insidenDiproses }}</p>
        </x-card>
        <x-card class="text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Selesai</p>
            <p class="mt-1 text-3xl font-bold text-emerald-700">{{ $insidenSelesai }}</p>
        </x-card>
        <x-card class="text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ditolak</p>
            <p class="mt-1 text-3xl font-bold text-red-600">{{ $insidenDitolak }}</p>
        </x-card>
    </div>

    <div class="grid grid-cols-1 gap-6">

        {{-- Distribusi per Jenis Insiden --}}
        <div>
            <x-card>
                <h2 class="text-sm font-bold text-slate-800 mb-3">Per Jenis Insiden</h2>
                @if ($perJenis->isEmpty())
                    <p class="text-sm text-slate-500 text-center py-6">Tidak ada data untuk periode ini.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($perJenis as $item)
                            <li>
                                <div class="mb-1 flex items-center justify-between gap-3 text-sm">
                                    <span class="text-slate-700">{{ $item->label }}</span>
                                    <span class="shrink-0 rounded bg-slate-100 px-2 py-0.5 text-xs font-bold text-slate-900">{{ $item->total }}</span>
                                </div>
                                <div class="h-1.5 w-full rounded-full bg-slate-100" aria-hidden="true">
                                    <div class="h-1.5 rounded-full bg-forest-600" style="width: {{ $totalInsiden > 0 ? round(($item->total / $totalInsiden) * 100) : 0 }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            {{-- ## [PBI-29] Kotak detail pengelompokan insiden (Cluster) yang dipilih dari dropdown --}}
            {{-- Cluster Info --}}
            @if ($clustersAda)
                <x-card class="mt-4">
                    <h2 class="text-sm font-bold text-slate-800 mb-3">Pengelompokan Insiden (Cluster)</h2>
                    @if ($clusters->isEmpty())
                        <p class="text-xs text-slate-500">Belum ada data cluster.</p>
                    @elseif ($clusterDipilih)
                        <div class="text-xs space-y-1 text-slate-700">
                            <p><span class="font-semibold">Cluster ID:</span> {{ $clusterDipilih->id }}</p>
                            <p><span class="font-semibold">Jumlah Laporan:</span> {{ $clusterDipilih->report_count }}</p>
                            <p><span class="font-semibold">Radius:</span> {{ $clusterDipilih->radius_km }} km</p>
                            <p><span class="font-semibold">Sentroid:</span>
                                {{ $clusterDipilih->centroid_latitude }},
                                {{ $clusterDipilih->centroid_longitude }}
                            </p>
                            <p><span class="font-semibold">Status:</span> {{ $clusterDipilih->status }}</p>
                        </div>
                    @else
                        <p class="text-xs text-slate-500">Pilih cluster dari dropdown untuk melihat detail.</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($clusters->take(5) as $cl)
                                <li class="flex justify-between text-xs text-slate-600">
                                    <span>Cluster {{ $cl->id }}</span>
                                    <span class="font-semibold">{{ $cl->report_count }} lap.</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-card>
            @endif
        </div>
    </div>
</div>

{{-- Data untuk Leaflet & Grafik --}}
@once
<script>
    window.dashboardMapData = {
        points: @json($poinPetaJson),
        @if ($clusterDipilih)
        cluster: {
            lat: {{ (float) $clusterDipilih->centroid_latitude }},
            lng: {{ (float) $clusterDipilih->centroid_longitude }},
            radius_km: {{ (float) $clusterDipilih->radius_km }},
        },
        @else
        cluster: null,
        @endif
    };
    window.dashboardChartsData = {
        categories: @json($kategoriKeseluruhan),
        last7Days: @json($laporan7Hari),
    };
</script>
@endonce
@endsection

@push('head')
    <script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
@endpush
