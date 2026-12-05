@extends('layouts.app')

@section('title', 'Beranda Ranger')

@section('content')
    <div class="space-y-5">
        <x-card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-forest-900">Beranda Ranger</h1>
                    <p class="mt-2 text-sm text-slate-600">Halo, {{ auth()->user()->name }}.</p>
                </div>
                <span data-connectivity-badge data-variant="card" data-state="online"
                      class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">
                    <span data-connectivity-dot class="inline-block h-2 w-2 rounded-full bg-emerald-500"></span>
                    <span data-connectivity-text>Online</span>
                </span>
            </div>
            <div class="mt-3 flex flex-wrap gap-4">
                <a href="{{ route('ranger.patrols.index') }}" class="inline-block text-forest-700 underline">Lihat tugas patroli</a>
                <a href="{{ route('ranger.cases.index') }}" class="inline-block text-forest-700 underline">Lihat tugas kasus insiden</a>
                <a href="{{ route('ranger.incidents.create') }}" class="inline-block text-forest-700 underline">Lapor insiden lapangan</a>
            </div>
        </x-card>

        <x-card data-ranger-offline-summary>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Status Penyimpanan Lokal (Offline)</h2>
                    <p class="text-xs text-slate-500" data-offline-storage-status>Memeriksa penyimpanan lokal perangkat...</p>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3">
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-3 text-center">
                    <span class="block text-xs font-medium text-amber-800">Tertunda</span>
                    <span data-offline-pending-count class="mt-1 block text-xl font-bold text-amber-900">0</span>
                </div>
                <div class="rounded-xl border border-red-200 bg-red-50 px-3 py-3 text-center">
                    <span class="block text-xs font-medium text-red-800">Gagal</span>
                    <span data-offline-failed-count class="mt-1 block text-xl font-bold text-red-900">0</span>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-3 text-center">
                    <span class="block text-xs font-medium text-emerald-800">Tersinkron</span>
                    <span data-offline-synced-count class="mt-1 block text-xl font-bold text-emerald-900">0</span>
                </div>
            </div>

            <div class="mt-4 space-y-2" data-offline-queue-preview>
                <p class="text-xs text-slate-500">Memuat antrean penyimpanan lokal...</p>
            </div>
        </x-card>
    </div>
@endsection
