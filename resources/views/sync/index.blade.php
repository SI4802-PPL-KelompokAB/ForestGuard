@extends('layouts.app')

@section('title', 'Sync Center - ForestGuard')

@section('content')
<div class="space-y-6">
    <div class="fg-hero flex flex-wrap items-start justify-between gap-4">
        <x-ui.contour />
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Sync Center</h1>
            <p class="mt-1 text-sm text-slate-600">Pantau data offline dan kirim ulang saat koneksi tersedia.</p>
        </div>
        <form method="POST" action="{{ route('sync.process') }}">
            @csrf
            <button class="rounded-lg bg-forest-700 px-4 py-2 text-sm font-semibold text-white hover:bg-forest-800">Sinkronkan Sekarang</button>
        </form>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        @foreach ([['pending', 'Pending'], ['synced', 'Synced'], ['failed', 'Failed']] as [$key, $label])
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats->get($key, 0) }}</p>
            </div>
        @endforeach
    </div>

    <x-card class="overflow-hidden p-0">
        <x-ui.table label="Antrean sinkronisasi" class="fg-responsive-table">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Jenis Data</th>
                        <th class="px-4 py-3">Client UUID</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Percobaan</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($records as $record)
                        <tr>
                            <td data-label="Jenis data" class="px-4 py-3 font-medium text-slate-800">{{ str_replace('_', ' ', ucfirst($record->entity_type)) }}</td>
                            <td data-label="Kode perangkat" class="px-4 py-3 font-mono text-xs text-slate-500">{{ $record->client_uuid }}</td>
                            <td data-label="Status" class="px-4 py-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold">{{ $record->status->value }}</span></td>
                            <td data-label="Percobaan" class="px-4 py-3">{{ $record->attempts }}</td>
                            <td data-label="Aksi" class="px-4 py-3"><a class="font-semibold text-forest-700 underline" href="{{ route('sync.show', $record) }}">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada antrean sinkronisasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.table>
        <div class="border-t border-slate-100 px-4 py-3">{{ $records->links() }}</div>
    </x-card>
</div>
@endsection
