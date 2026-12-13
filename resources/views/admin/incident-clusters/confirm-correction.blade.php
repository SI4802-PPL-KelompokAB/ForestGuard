@extends('layouts.app')

@section('title', 'Konfirmasi perubahan cluster')

@section('content')
<div class="mx-auto max-w-3xl">
    <x-ui.drawer id="cluster-confirmation" heading-id="cluster-confirmation-title" title="Konfirmasi perubahan cluster" data-cluster-confirmation open>
        <p class="mt-2 text-sm text-slate-700">
            Cluster #{{ $source->id }}@if ($target) menuju cluster #{{ $target->id }}@endif.
            Penugasan pada laporan individual tetap berlaku.
        </p>
        @if ($source->leadRanger)
            <p class="mt-2 text-sm">Penanggung jawab sumber: {{ $source->leadRanger->name }}</p>
        @endif
        @if ($target?->leadRanger)
            <p class="mt-2 text-sm">Penanggung jawab tujuan: {{ $target->leadRanger->name }}</p>
        @endif
        <ul class="my-4 list-disc space-y-1 pl-5 text-sm" dusk="assignment-impact">
            @foreach ($assignments as $assignment)
                <li>{{ $assignment->incident->code }} — {{ $assignment->ranger?->name ?? 'Ranger tidak tersedia' }}</li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('admin.incident-clusters.correct', $source) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="operation" value="{{ $operation }}">
            <input type="hidden" name="revision" value="{{ $revision }}">
            <input type="hidden" name="confirmation" value="{{ $token }}">
            @if ($target)
                <input type="hidden" name="target_cluster_id" value="{{ $target->id }}">
            @endif
            @foreach ($selected as $incidentId)
                <input type="hidden" name="incident_ids[]" value="{{ $incidentId }}">
            @endforeach
            @if ($leadCluster)
                <div>
                    <label for="cluster-ranger" class="block text-sm font-semibold">Ranger penanggung jawab cluster #{{ $leadCluster->id }}</label>
                    <select id="cluster-ranger" name="ranger_id" dusk="cluster-ranger" class="mt-1 rounded-lg border-slate-300" required>
                        <option value="">Pilih Ranger</option>
                        @foreach ($rangers as $ranger)
                            <option value="{{ $ranger->id }}">{{ $ranger->name }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <p class="text-sm text-slate-700">Cluster sumber akan menjadi nonaktif tanpa anggota.</p>
            @endif
            <div class="flex items-center gap-3">
                <button type="submit" dusk="cluster-confirm" class="rounded-lg bg-forest-800 px-4 py-2 text-sm font-semibold text-white">Konfirmasi dan simpan</button>
                <a dusk="cluster-cancel" class="text-sm font-semibold text-slate-700 hover:underline" href="{{ route('admin.incident-clusters.show', $source) }}">Batal</a>
            </div>
        </form>
    </x-ui.drawer>
</div>
@endsection
