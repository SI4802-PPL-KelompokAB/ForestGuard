@extends('layouts.app')

@section('title', 'Cluster #' . $cluster->id)

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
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

    <x-card>
        <h2 class="text-base font-bold text-slate-900">Ringkasan penanganan laporan anggota</h2>
        <ul class="mt-3 flex flex-wrap gap-2">
            @foreach ($statusCounts as $status => $count)
                <li class="rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-700">{{ $status }} · {{ $count }} laporan</li>
            @endforeach
        </ul>
    </x-card>

    <x-card class="overflow-hidden p-0">
        <h2 class="px-4 py-3 text-base font-bold text-slate-900">Laporan anggota</h2>
        <div class="overflow-x-auto">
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
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.incidents.show', $incident) }}"
                                   class="font-mono font-semibold text-forest-800 hover:underline">{{ $incident->code }}</a>
                                <span class="block text-xs text-slate-600">{{ $incident->incidentType?->name ?? 'Tanpa jenis' }}</span>
                            </td>
                            <td class="px-4 py-3">{{ $incident->forestArea?->name ?? 'Kawasan belum tercatat' }}</td>
                            <td class="px-4 py-3">{{ $incident->caseStatus?->name ?? 'Status belum tercatat' }}</td>
                            <td class="px-4 py-3">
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
        </div>
    </x-card>
</div>
@endsection
