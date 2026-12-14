@extends('layouts.app')
{{-- PBI-04: Tampilan halaman master data Admin. --}}

@section('title', 'Data Master - Kawasan Hutan')

@section('content')
    <div class="fg-hero mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <x-ui.contour />
        <div>
            <h1 class="text-xl font-semibold text-forest-900">Manajemen Data Master</h1>
            <p class="mt-1 text-sm text-slate-600">Kelola kamus data kawasan konservasi dan wilayah hutan.</p>
        </div>
        <a href="{{ route('admin.master.forest-areas.create') }}"
           class="inline-flex items-center justify-center rounded-lg bg-forest-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest-800">
            Tambah kawasan
        </a>
    </div>

    @include('admin.master._nav')

    <x-card class="mb-5">
        <form method="GET" action="{{ route('admin.master.forest-areas.index') }}" class="grid gap-3 md:grid-cols-3">
            <div>
                <label for="q" class="mb-1 block text-sm font-medium text-slate-700">Cari</label>
                <input id="q" name="q" value="{{ $q }}" placeholder="Nama kawasan atau deskripsi"
                       class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-forest-600 focus:outline-none focus:ring-2 focus:ring-forest-100">
            </div>
            <div>
                <label for="status" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                <select id="status" name="status"
                        class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-forest-600 focus:outline-none focus:ring-2 focus:ring-forest-100">
                    <option value="" @selected($status === '')>Semua status</option>
                    <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                    <option value="terhapus" @selected($status === 'terhapus')>Terhapus</option>
                </select>
            </div>
            <div class="flex items-end">
                <x-button type="submit">Terapkan</x-button>
            </div>
        </form>
    </x-card>

    <x-card class="overflow-hidden p-0">
        <x-ui.table label="Daftar kawasan hutan" class="fg-responsive-table">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 font-medium">Nama Kawasan</th>
                        <th class="px-4 py-3 font-medium">Luas (Ha)</th>
                        <th class="px-4 py-3 font-medium">Titik Pusat (Lat, Lng)</th>
                        <th class="px-4 py-3 font-medium">Jumlah Checkpoint</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($forestAreas as $area)
                        <tr class="border-t border-slate-100">
                            <td data-label="Nama Kawasan" class="px-4 py-3">
                                <p class="font-medium text-slate-800">{{ $area->name }}</p>
                                @if ($area->description)
                                    <p class="text-xs text-slate-500 line-clamp-1">{{ $area->description }}</p>
                                @endif
                            </td>
                            <td data-label="Luas (Ha)" class="px-4 py-3 text-slate-700">{{ number_format($area->area_ha, 2, ',', '.') }} ha</td>
                            <td data-label="Titik Pusat (Lat, Lng)" class="px-4 py-3 text-slate-600">{{ $area->center_lat }}, {{ $area->center_lng }}</td>
                            <td data-label="Jumlah Checkpoint" class="px-4 py-3 text-slate-700">{{ $area->checkpoints_count }} titik</td>
                            <td data-label="Status" class="px-4 py-3">
                                @if ($area->trashed())
                                    <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">Terhapus</span>
                                @else
                                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">Aktif</span>
                                @endif
                            </td>
                            <td data-label="Aksi" class="px-4 py-3">
                                <div class="flex flex-wrap gap-2">
                                    @if ($area->trashed())
                                        <form method="POST" action="{{ route('admin.master.forest-areas.restore', $area) }}"
                                              data-confirm="Apakah Anda yakin ingin memulihkan kawasan ini?">
                                            @csrf
                                            <button type="submit" class="text-sm font-medium text-forest-700 hover:underline">Pulihkan</button>
                                        </form>
                                    @else
                                        <a href="{{ route('admin.master.forest-areas.edit', $area) }}" class="text-sm font-medium text-forest-700 hover:underline">Ubah</a>
                                        <form method="POST" action="{{ route('admin.master.forest-areas.destroy', $area) }}"
                                              data-confirm="Apakah Anda yakin ingin menghapus kawasan ini? Checkpoint di kawasan ini juga akan dinonaktifkan sementara.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm font-medium text-red-700 hover:underline">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">Tidak ada data kawasan hutan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.table>
        @if ($forestAreas->hasPages())
            <div class="border-t border-slate-100 px-4 py-3">
                {{ $forestAreas->links() }}
            </div>
        @endif
    </x-card>
@endsection
