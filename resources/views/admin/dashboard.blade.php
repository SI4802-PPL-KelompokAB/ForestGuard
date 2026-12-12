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

    {{-- Ringkasan Eksekutif (PBI-23) --}}
    <div data-dashboard-kpi-summary class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
        <x-card data-kpi="patroli-selesai" class="text-center border-l-4 border-l-emerald-600">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Patroli selesai</p>
            <p class="mt-1 text-3xl font-bold text-emerald-700" data-kpi-value>{{ $patroliSelesai }}</p>
        </x-card>
        <x-card data-kpi="insiden-tercatat" class="text-center border-l-4 border-l-slate-600">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Insiden tercatat</p>
            <p class="mt-1 text-3xl font-bold text-slate-900" data-kpi-value>{{ $insidenTercatat }}</p>
        </x-card>
        <x-card data-kpi="kasus-aktif" class="text-center border-l-4 border-l-amber-500">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kasus aktif</p>
            <p class="mt-1 text-3xl font-bold text-amber-600" data-kpi-value>{{ $kasusAktif }}</p>
        </x-card>
        <x-card data-kpi="kasus-selesai" class="text-center border-l-4 border-l-forest-600">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Kasus selesai</p>
            <p class="mt-1 text-3xl font-bold text-forest-700" data-kpi-value>{{ $kasusSelesai }}</p>
        </x-card>
        <x-card data-kpi="menunggu-verifikasi" class="text-center border-l-4 border-l-rose-500 col-span-2 sm:col-span-1">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Menunggu verifikasi</p>
            <p class="mt-1 text-3xl font-bold text-rose-600" data-kpi-value>{{ $menungguVerifikasi }}</p>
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
                <div class="w-full overflow-x-auto">
                    <canvas id="insiden-kategori-chart" class="w-full" height="220"></canvas>
                </div>
            @endif
        </x-card>

        <x-card>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-slate-800">Laporan masuk 7 hari</h2>
                <span class="text-xs text-slate-500">Tren harian terakhir</span>
            </div>
            <div class="w-full overflow-x-auto">
                <canvas id="laporan-7hari-chart" class="w-full" height="220"></canvas>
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

@push('scripts')
    {{-- Leaflet JS & Chart.js --}}
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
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

        (function () {
            const chartData = window.dashboardChartsData || {};

            function renderWithChartJs(canvas, items, barColor, horizontal) {
                if (typeof window.Chart === 'undefined') {
                    return false;
                }

                new window.Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: items.map(function (item) { return String(item.label || ''); }),
                        datasets: [{
                            data: items.map(function (item) { return Number(item.total) || 0; }),
                            backgroundColor: barColor,
                            borderRadius: 4,
                        }],
                    },
                    options: {
                        indexAxis: horizontal ? 'y' : 'x',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { beginAtZero: true, ticks: { precision: 0 } },
                            y: { beginAtZero: true, ticks: { precision: 0 } },
                        },
                    },
                });

                canvas.dataset.chartRendered = 'true';
                return true;
            }

            function drawHorizontalBarFallback(canvas, items, barColor) {
                const ctx = canvas.getContext('2d');
                const width = canvas.parentElement ? Math.max(canvas.parentElement.clientWidth, 320) : 480;
                const height = parseInt(canvas.getAttribute('height') || '220', 10);
                canvas.width = width;
                canvas.height = height;
                ctx.clearRect(0, 0, width, height);

                const padTop = 12;
                const padBottom = 16;
                const padLeft = 126;
                const padRight = 36;
                const plotWidth = Math.max(80, width - padLeft - padRight);
                const plotHeight = height - padTop - padBottom;
                const maxVal = Math.max(1, ...items.map(function (item) { return Number(item.total) || 0; }));
                const step = plotHeight / items.length;
                const barHeight = Math.max(10, Math.min(22, step * 0.6));

                ctx.font = '11px system-ui, -apple-system, sans-serif';

                items.forEach(function (item, idx) {
                    const value = Number(item.total) || 0;
                    const barWidth = (value / maxVal) * plotWidth;
                    const y = padTop + idx * step + (step - barHeight) / 2;

                    const label = String(item.label || '');
                    const shortLabel = label.length > 17 ? label.slice(0, 16) + '…' : label;
                    ctx.fillStyle = '#475569';
                    ctx.textAlign = 'right';
                    ctx.fillText(shortLabel, padLeft - 8, y + barHeight / 2 + 4);

                    ctx.fillStyle = barColor;
                    ctx.fillRect(padLeft, y, barWidth, barHeight);

                    ctx.fillStyle = '#0f172a';
                    ctx.textAlign = 'left';
                    ctx.fillText(String(value), padLeft + barWidth + 6, y + barHeight / 2 + 4);
                });

                canvas.dataset.chartRendered = 'true';
            }

            function drawVerticalBarFallback(canvas, items, barColor) {
                const ctx = canvas.getContext('2d');
                const width = canvas.parentElement ? Math.max(canvas.parentElement.clientWidth, 320) : 480;
                const height = parseInt(canvas.getAttribute('height') || '220', 10);
                canvas.width = width;
                canvas.height = height;

                ctx.clearRect(0, 0, width, height);

                const padTop = 24;
                const padBottom = 42;
                const padLeft = 36;
                const padRight = 16;
                const plotWidth = width - padLeft - padRight;
                const plotHeight = height - padTop - padBottom;

                const maxVal = Math.max(1, ...items.map(function (item) { return Number(item.total) || 0; }));
                const step = plotWidth / items.length;
                const barWidth = Math.max(14, Math.min(44, step * 0.55));

                ctx.strokeStyle = '#e2e8f0';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(padLeft, padTop + plotHeight);
                ctx.lineTo(width - padRight, padTop + plotHeight);
                ctx.stroke();

                ctx.font = '11px system-ui, -apple-system, sans-serif';
                ctx.textAlign = 'center';

                items.forEach(function (item, idx) {
                    const value = Number(item.total) || 0;
                    const barHeight = (value / maxVal) * (plotHeight - 8);
                    const x = padLeft + idx * step + (step - barWidth) / 2;
                    const y = padTop + plotHeight - barHeight;

                    ctx.fillStyle = barColor;
                    ctx.fillRect(x, y, barWidth, barHeight);

                    ctx.fillStyle = '#0f172a';
                    ctx.fillText(String(value), x + barWidth / 2, Math.max(12, y - 6));

                    const label = String(item.label || '');
                    const shortLabel = label.length > 11 ? label.slice(0, 10) + '…' : label;
                    ctx.fillStyle = '#475569';
                    ctx.fillText(shortLabel, x + barWidth / 2, padTop + plotHeight + 16);
                });

                canvas.dataset.chartRendered = 'true';
            }

            function drawBarChart(canvasId, items, barColor, horizontal) {
                const canvas = document.getElementById(canvasId);
                if (!canvas || !canvas.getContext || !Array.isArray(items) || items.length === 0) {
                    return;
                }

                if (renderWithChartJs(canvas, items, barColor, horizontal)) {
                    return;
                }

                if (horizontal) {
                    drawHorizontalBarFallback(canvas, items, barColor);
                } else {
                    drawVerticalBarFallback(canvas, items, barColor);
                }
            }

            drawBarChart('insiden-kategori-chart', chartData.categories || [], '#15803d', true);
            drawBarChart('laporan-7hari-chart', chartData.last7Days || [], '#0284c7', false);
        })();
    </script>
@endpush
