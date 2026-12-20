@props([
    'title' => 'Peta GIS',
    'subtitle' => 'Rute, checkpoint, insiden, dan peta risiko kawasan hutan Jawa Barat',
    'dataUrl',
    'initialData',
    'incidentTypes',
    'caseStatuses',
    'clusters' => collect(),
    'selectedTypeId' => null,
    'selectedStatusId' => null,
    'selectedClusterId' => null,
    'selectedPeriod' => 'all',
    'showHeatmapToggle' => true,
    'scopeNote' => null,
])

<div data-gis-workspace
     data-gis-data-url="{{ $dataUrl }}"
     class="space-y-5">

    <div class="fg-hero flex flex-wrap items-center justify-between gap-3">
        <x-ui.contour />
        <div>
            <h1 class="text-xl font-bold text-slate-900">{{ $title }}</h1>
            <p class="text-sm text-slate-500">{{ $subtitle }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
            <span class="rounded-full bg-emerald-50 px-3 py-1 text-emerald-800">
                Rute: <span data-gis-count="routes">{{ $initialData['summary']['routes_count'] ?? 0 }}</span>
            </span>
            <span class="rounded-full bg-sky-50 px-3 py-1 text-sky-800">
                Checkpoint: <span data-gis-count="checkpoints">{{ $initialData['summary']['checkpoints_count'] ?? 0 }}</span>
            </span>
            <span class="rounded-full bg-rose-50 px-3 py-1 text-rose-800">
                Insiden: <span data-gis-count="incidents">{{ $initialData['summary']['incidents_count'] ?? 0 }}</span>
            </span>
        </div>
    </div>

    <div class="grid min-w-0 gap-5 lg:grid-cols-3 xl:grid-cols-4">
        {{-- Canvas Peta Leaflet --}}
        <div class="min-w-0 space-y-3 lg:col-span-2 xl:col-span-3">
            <div data-gis-empty
                 {{ ($initialData['summary']['incidents_count'] ?? 0) > 0 ? 'hidden' : '' }}
                 class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800">
                Tidak ada data insiden untuk filter yang dipilih.
            </div>

            <x-ui.map-card label="Peta kawasan hutan">
                <div id="gis-map"
                     class="relative z-0 w-full bg-slate-100"
                     aria-label="Peta rute patroli dan insiden hutan"
                     style="height: 540px; min-height: 460px; width: 100%; display: block;">
                </div>

                {{-- Legenda Peta --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50 px-4 py-2.5 text-xs text-slate-600">
                    <div class="flex flex-wrap items-center gap-4">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block h-2.5 w-4 rounded-sm bg-emerald-600"></span>
                            Batas &amp; Rute Patroli
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block h-3 w-3 rounded-full bg-sky-600"></span>
                            Checkpoint
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="inline-block h-3 w-3 rounded-full bg-red-600"></span>
                            Insiden
                        </span>
                        <span data-gis-incident-legend class="flex flex-wrap gap-3"></span>
                    </div>
                    <div data-gis-heatmap-legend hidden class="flex items-center gap-2 font-medium text-slate-700">
                        <span>Kepadatan Risiko Area:</span>
                        <span class="inline-block h-2.5 w-20 rounded-full" style="background: linear-gradient(90deg, #facc15, #f97316, #dc2626);"></span>
                        <span>Rendah &rarr; Tinggi</span>
                    </div>
                </div>
                <details class="mt-3">
                    <summary>Daftar insiden pada peta</summary>
                    <ul data-gis-incident-list class="mt-2 space-y-1"></ul>
                </details>
            </x-ui.map-card>
        </div>

        {{-- Panel Filter & Layer Kontrol --}}
        <aside data-gis-controls class="space-y-4">
            <x-card class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900">Filter &amp; Layer Peta</h2>
                    <button type="button" data-gis-reset class="text-xs font-semibold text-forest-700 hover:underline">Reset</button>
                </div>

                <div>
                    <label for="gis-filter-type" class="mb-1 block text-xs font-semibold text-slate-700">Tipe insiden</label>
                    <select id="gis-filter-type" name="incident_type_id" data-gis-filter="incident_type_id"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800">
                        <option value="">Semua tipe</option>
                        @foreach ($incidentTypes as $type)
                            <option value="{{ $type->id }}" @selected($selectedTypeId === $type->id)>{{ $type->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="gis-filter-status" class="mb-1 block text-xs font-semibold text-slate-700">Status</label>
                    <select id="gis-filter-status" name="case_status_id" data-gis-filter="case_status_id"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800">
                        <option value="">Semua status</option>
                        @foreach ($caseStatuses as $status)
                            <option value="{{ $status->id }}" @selected($selectedStatusId === $status->id)>{{ $status->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="gis-filter-period" class="mb-1 block text-xs font-semibold text-slate-700">Periode</label>
                    <select id="gis-filter-period" name="period" data-gis-filter="period"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800">
                        <option value="all" @selected($selectedPeriod === 'all')>Semua</option>
                        <option value="month" @selected($selectedPeriod === 'month')>Bulan ini</option>
                        <option value="year" @selected($selectedPeriod === 'year')>Tahun ini</option>
                    </select>
                </div>

                @if ($clusters->isNotEmpty())
                    <div>
                        <label for="gis-filter-cluster" class="mb-1 block text-xs font-semibold text-slate-700">Cluster insiden</label>
                        <select id="gis-filter-cluster" name="cluster_id" data-gis-filter="cluster_id"
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800">
                            <option value="">Semua cluster</option>
                            @foreach ($clusters as $cluster)
                                <option value="{{ $cluster->id }}" @selected($selectedClusterId === $cluster->id)
                                    @if ($cluster->status === 'processed' && $cluster->report_count > 0)
                                        data-latitude="{{ $cluster->centroid_latitude }}" data-longitude="{{ $cluster->centroid_longitude }}"
                                        data-count="{{ $cluster->report_count }}" data-url="{{ route('admin.incident-clusters.show', $cluster) }}"
                                    @endif>
                                    Cluster #{{ $cluster->id }} ({{ $cluster->report_count }} laporan)
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <fieldset class="border-t border-slate-100 pt-3">
                    <legend class="mb-2 text-xs font-semibold text-slate-700">Layer Aktif</legend>
                    <div class="grid grid-cols-2 gap-2.5 text-sm text-slate-700">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="checkbox" data-gis-layer="routes" checked class="rounded border-slate-300 text-forest-700 focus:ring-forest-600">
                            <span>Rute</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="checkbox" data-gis-layer="checkpoints" checked class="rounded border-slate-300 text-forest-700 focus:ring-forest-600">
                            <span>Checkpoint</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="checkbox" data-gis-layer="incidents" checked class="rounded border-slate-300 text-forest-700 focus:ring-forest-600">
                            <span>Insiden</span>
                        </label>
                        @if ($showHeatmapToggle)
                            <label class="flex cursor-pointer items-center gap-2">
                                <input type="checkbox" data-gis-layer="heatmap" class="rounded border-slate-300 text-forest-700 focus:ring-forest-600">
                                <span>Peta risiko</span>
                            </label>
                        @endif
                        @if ($clusters->isNotEmpty())
                            <label class="flex cursor-pointer items-center gap-2">
                                <input type="checkbox" data-gis-layer="clusters">
                                <span>Cluster</span>
                            </label>
                        @endif
                    </div>
                </fieldset>

                @if ($scopeNote)
                    <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500">{{ $scopeNote }}</p>
                @endif
            </x-card>

            {{-- Kartu Info Ringkas Insiden Terpilih --}}
            <x-card data-gis-selected-incident hidden class="border-forest-200"></x-card>
        </aside>
    </div>

    <script id="gis-initial-data" type="application/json">@json($initialData)</script>
    @if ($clusters->isNotEmpty())
        <x-ui.drawer heading-id="gis-cluster-title" title="Ringkasan cluster" data-gis-cluster-drawer>
            <p class="my-4" data-gis-cluster-summary></p>
            <div class="flex flex-wrap gap-2">
                <x-ui.btn href="#" variant="pri" data-gis-cluster-link>Lihat detail cluster</x-ui.btn>
                <x-ui.btn data-gis-cluster-close autofocus>Tutup</x-ui.btn>
            </div>
        </x-ui.drawer>
    @endif
</div>
