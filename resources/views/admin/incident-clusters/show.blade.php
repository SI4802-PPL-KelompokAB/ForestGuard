@extends('layouts.app')

@section('title', 'Cluster #' . $cluster->id)

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="fg-hero flex flex-wrap items-center justify-between gap-3">
        <x-ui.contour />
        <h1 class="text-2xl font-bold text-forest-950">Cluster #{{ $cluster->id }}</h1>
        <a href="{{ route('admin.incident-clusters.index') }}"
           class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            Kembali ke daftar cluster
        </a>
    </div>

    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-slate-600">Kawasan anggota</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $cluster->incidents->pluck('forestArea.name')->filter()->unique()->sort()->implode(', ') ?: 'Kawasan belum tercatat' }}</dd>
            </div>
            <div>
                <dt class="text-slate-600">Centroid</dt>
                <dd dusk="cluster-centroid" class="mt-1 font-mono text-slate-900">{{ $cluster->centroid_latitude }}, {{ $cluster->centroid_longitude }}</dd>
            </div>
            <div>
                <dt class="text-slate-600">Jumlah laporan</dt>
                <dd dusk="cluster-member-count" class="mt-1 font-semibold text-slate-900">{{ $cluster->incidents->count() }} laporan</dd>
            </div>
            <div>
                <dt class="text-slate-600">Status pengelompokan</dt>
                <dd class="mt-1 font-semibold text-slate-900">Selesai diproses</dd>
            </div>
        </dl>
    </x-card>

    <x-ui.map-card label="Peta laporan anggota">
        <div data-incident-cluster-map class="fg-dashboard-map" aria-label="Lokasi laporan anggota cluster"></div>
        @php
            $clusterMapData = [[
                'id' => $cluster->id,
                'centroid_latitude' => $cluster->centroid_latitude,
                'centroid_longitude' => $cluster->centroid_longitude,
                'radius_km' => $cluster->radius_km,
                'report_count' => $cluster->incidents->count(),
                'incidents' => $cluster->incidents->map(fn ($incident): array => [
                    'code' => $incident->code,
                    'latitude' => $incident->latitude,
                    'longitude' => $incident->longitude,
                    'type' => $incident->incidentType?->name,
                ])->values(),
            ]];
        @endphp
        <script id="incident-cluster-data" type="application/json">@json($clusterMapData)</script>
    </x-ui.map-card>

    <x-card>
        <h2 class="text-base font-bold text-slate-900">Ringkasan penanganan laporan anggota</h2>
        <p class="mt-2 text-sm text-slate-700" dusk="cluster-lead">
            Penanggung jawab cluster: {{ $cluster->leadRanger?->name ?? 'Belum dipilih' }}
        </p>
        <ul class="mt-3 flex flex-wrap gap-2">
            @foreach ($statusCounts as $status => $count)
                <li class="rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-700">{{ $status }} · {{ $count }} laporan</li>
            @endforeach
        </ul>
    </x-card>

    <x-card>
        <h2 class="text-base font-bold text-slate-900">Kelola cluster</h2>
        <form id="cluster-correction" method="POST" action="{{ route('admin.incident-clusters.correct', $cluster) }}" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <div>
                <label class="block text-sm font-semibold" for="cluster-operation">Tindakan</label>
                <select id="cluster-operation" name="operation" dusk="cluster-operation" class="mt-1 w-full rounded-lg border-slate-300 sm:w-auto">
                    <option value="">Pilih tindakan</option>
                    <option value="merge" @selected(old('operation') === 'merge')>Gabung cluster</option>
                    <option value="split" @selected(old('operation') === 'split')>Pisah laporan</option>
                    <option value="move" @selected(old('operation') === 'move')>Pindah laporan</option>
                </select>
            </div>
            <fieldset id="cluster-members-field">
                <legend class="text-sm font-semibold">Laporan anggota</legend>
                <div class="mt-2 flex flex-wrap gap-3">
                    @foreach ($cluster->incidents as $incident)
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <input type="checkbox" name="incident_ids[]" dusk="member-{{ $incident->id }}" value="{{ $incident->id }}"
                                   @checked(in_array((string) $incident->id, (array) old('incident_ids', []), false))>
                            {{ $incident->code }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset id="cluster-target-field">
                <label class="block text-sm font-semibold" for="cluster-target">Cluster tujuan</label>
                <select id="cluster-target" name="target_cluster_id" dusk="cluster-target" class="mt-1 w-full rounded-lg border-slate-300 sm:w-auto">
                    <option value="">Pilih cluster tujuan</option>
                    @foreach ($destinations as $destination)
                        <option value="{{ $destination->id }}" @selected((string) old('target_cluster_id') === (string) $destination->id)>Cluster #{{ $destination->id }}</option>
                    @endforeach
                </select>
            </fieldset>
            <div class="flex items-center gap-3">
                <button type="submit" dusk="cluster-save" class="rounded-lg bg-forest-800 px-4 py-2 text-sm font-semibold text-white">Simpan</button>
                <a class="text-sm font-semibold text-slate-700 hover:underline" href="{{ route('admin.incident-clusters.show', $cluster) }}">Batal</a>
            </div>
        </form>
    </x-card>

    <x-card class="overflow-hidden p-0">
        <h2 class="px-4 py-3 text-base font-bold text-slate-900">Laporan anggota</h2>
        <x-ui.table label="Laporan anggota" class="fg-responsive-table">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                    <tr>
                        <th scope="col" class="px-4 py-3">Laporan</th>
                        <th scope="col" class="px-4 py-3">Kawasan</th>
                        <th scope="col" class="px-4 py-3">Status laporan</th>
                        <th scope="col" class="px-4 py-3">Ranger yang ditugaskan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($cluster->incidents as $incident)
                        <tr>
                            <td data-label="Laporan" class="px-4 py-3">
                                <a href="{{ route('admin.incidents.show', $incident) }}"
                                   class="font-mono font-semibold text-forest-800 hover:underline">{{ $incident->code }}</a>
                                <span class="block text-xs text-slate-600">{{ $incident->incidentType?->name ?? 'Tanpa jenis' }}</span>
                            </td>
                            <td data-label="Kawasan" class="px-4 py-3">{{ $incident->forestArea?->name ?? 'Kawasan belum tercatat' }}</td>
                            <td data-label="Status laporan" class="px-4 py-3">{{ $incident->caseStatus?->name ?? 'Status belum tercatat' }}</td>
                            <td data-label="Ranger yang ditugaskan" class="px-4 py-3">
                                {{ $incident->assignments->pluck('ranger.name')->filter()->unique()->sort()->implode(', ') ?: 'Belum ditugaskan' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-5 text-slate-600">Cluster ini tidak lagi memiliki laporan anggota.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.table>
    </x-card>
</div>
<script>
    (() => {
        const operation = document.querySelector('#cluster-operation');
        const members = document.querySelector('#cluster-members-field');
        const target = document.querySelector('#cluster-target-field');
        const updateFields = () => {
            members.hidden = members.disabled = !['split', 'move'].includes(operation.value);
            target.hidden = target.disabled = !['merge', 'move'].includes(operation.value);
        };
        operation.addEventListener('change', updateFields);
        updateFields();
    })();
</script>
@endsection
