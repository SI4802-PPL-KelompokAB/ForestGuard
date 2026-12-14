@extends('layouts.app')

@section('title', 'Riwayat koreksi cluster')

@section('content')
<div class="mx-auto max-w-5xl space-y-4">
    <div class="fg-hero flex flex-wrap items-center justify-between gap-3">
        <x-ui.contour />
        <h1 class="text-2xl font-bold text-forest-950">Riwayat koreksi cluster</h1>
        <a class="text-sm font-semibold text-forest-800 hover:underline" href="{{ route('admin.incident-clusters.index') }}">Kembali ke daftar cluster</a>
    </div>
    <x-card>
        <ul class="divide-y divide-slate-200">
            @forelse ($corrections as $correction)
                <li class="py-3 text-sm">
                    <p class="font-semibold">
                        {{ ['merge' => 'Gabung', 'split' => 'Pisah', 'move' => 'Pindah'][$correction->operation] }}
                        Cluster #{{ $correction->source_cluster_id }}@if ($correction->target_cluster_id) ke #{{ $correction->target_cluster_id }}@endif
                    </p>
                    <p>{{ $correction->created_at }} · {{ $correction->admin_name }}</p>
                    <p>{{ count(json_decode($correction->incident_ids, true)) }} laporan diproses</p>
                    @if ($correction->ranger_name)
                        <p>Penanggung jawab cluster: {{ $correction->ranger_name }}</p>
                    @endif
                </li>
            @empty
                <li class="py-3 text-sm text-slate-600">Belum ada koreksi cluster.</li>
            @endforelse
        </ul>
        {{ $corrections->links() }}
    </x-card>
</div>
@endsection
