@extends('layouts.app')

@section('title', 'Dasbor')

@push('head')
    {{-- Leaflet CSS --}}
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
@endpush

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Dasbor Pemantauan</h1>
            <p class="text-sm text-slate-500 mt-0.5">Ringkasan insiden hutan per periode</p>
        </div>

        {{-- Filter Periode --}}
        <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-center gap-2" id="filter-form">
            @if ($clustersAda)
                <a href="{{ route('admin.incident-clusters.index') }}"
                   class="rounded-lg border border-forest-200 px-3 py-1.5 text-sm font-semibold text-forest-800 hover:bg-forest-50">
                    Lihat cluster insiden
                </a>
            @endif
            <select name="year" id="year"
                onchange="document.getElementById('filter-form').submit()"
                class="rounded-lg border-slate-300 text-sm text-slate-700 py-1.5 px-3 focus:ring-forest-500 focus:border-forest-500">
                @foreach ($tahunTersedia as $t)
                    <option value="{{ $t }}" @selected($t === $year)>{{ $t }}</option>
                @endforeach
            </select>

            <select name="month" id="month"
                onchange="document.getElementById('filter-form').submit()"
                class="rounded-lg border-slate-300 text-sm text-slate-700 py-1.5 px-3 focus:ring-forest-500 focus:border-forest-500">
                @foreach (range(1, 12) as $m)
                    <option value="{{ $m }}" @selected($m === $month)>
                        {{ \Carbon\Carbon::create()->month($m)->locale('id')->isoFormat('MMMM') }}
                    </option>
                @endforeach
            </select>

            @if ($clustersAda && $clusters->isNotEmpty())
                <select name="cluster_id" id="cluster_id"
                    onchange="document.getElementById('filter-form').submit()"
                    class="rounded-lg border-slate-300 text-sm text-slate-700 py-1.5 px-3 focus:ring-forest-500 focus:border-forest-500">
                    <option value="">— Semua Cluster —</option>
                    @foreach ($clusters as $cl)
                        <option value="{{ $cl->id }}" @selected($cl->id === $clusterId)>
                            Cluster {{ $cl->id }} ({{ $cl->report_count }} laporan)
                        </option>
                    @endforeach
                </select>
            @endif
        </form>
    </div>

    {{-- Widget Metrik --}}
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

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Peta Sebaran Insiden --}}
        <div class="lg:col-span-2">
            <x-card>
                <h2 class="text-sm font-bold text-slate-800 mb-3">Peta Sebaran Insiden</h2>
                <div id="dashboard-map" class="rounded-lg border border-slate-200 bg-slate-100" style="height: 400px;"></div>
            </x-card>
        </div>

        {{-- Distribusi per Jenis Insiden --}}
        <div>
            <x-card>
                <h2 class="text-sm font-bold text-slate-800 mb-3">Per Jenis Insiden</h2>
                @if ($perJenis->isEmpty())
                    <p class="text-sm text-slate-500 text-center py-6">Tidak ada data untuk periode ini.</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($perJenis as $item)
                            <li class="flex items-center justify-between gap-3 text-sm">
                                <span class="truncate text-slate-700">{{ $item->label }}</span>
                                <span class="shrink-0 font-bold text-slate-900 bg-slate-100 rounded px-2 py-0.5 text-xs">
                                    {{ $item->total }}
                                </span>
                            </li>
                            <div class="h-1.5 w-full rounded-full bg-slate-100">
                                <div class="h-1.5 rounded-full bg-forest-600"
                                    style="width: {{ $totalInsiden > 0 ? round(($item->total / $totalInsiden) * 100) : 0 }}%">
                                </div>
                            </div>
                        @endforeach
                    </ul>
                @endif
            </x-card>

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

{{-- Data untuk Leaflet --}}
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
</script>
@endonce
@endsection

@push('scripts')
    {{-- Leaflet JS --}}
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        (function () {
            const mapEl = document.getElementById('dashboard-map');
            if (!mapEl) { return; }

            const map = L.map('dashboard-map').setView([-7.0, 107.6], 8);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 18,
            }).addTo(map);

            const data = window.dashboardMapData || {};
            const points = data.points || [];

            points.forEach(function (p) {
                L.circleMarker([p.lat, p.lng], {
                    radius: 6,
                    color: '#15803d',
                    fillColor: '#22c55e',
                    fillOpacity: 0.7,
                    weight: 1.5,
                })
                .bindPopup('<strong>' + p.code + '</strong><br>' + p.type)
                .addTo(map);
            });

            // Tampilkan lingkaran cluster jika ada
            if (data.cluster) {
                L.circle([data.cluster.lat, data.cluster.lng], {
                    radius: data.cluster.radius_km * 1000,
                    color: '#1d4ed8',
                    fillColor: '#3b82f6',
                    fillOpacity: 0.15,
                    weight: 2,
                }).addTo(map);

                map.setView([data.cluster.lat, data.cluster.lng], 11);
            } else if (points.length > 0) {
                const latlngs = points.map(function (p) { return [p.lat, p.lng]; });
                map.fitBounds(latlngs, { padding: [30, 30] });
            }
        })();
    </script>
@endpush
