@extends('layouts.app')

@section('title', 'Beranda Ranger')

@section('content')
    <div class="space-y-5">
        <x-ui.page-header title="Beranda Ranger" :subtitle="'Halo, '.auth()->user()->name.'. Tinjau patroli dan temuan lapangan Anda.'">
            <x-slot:actions>
                <x-ui.btn :href="route('ranger.incidents.create')" variant="sig" size="lg">
                    <x-ui.icon name="plus" size="18" /> Lapor insiden lapangan
                </x-ui.btn>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="grid gap-4 min-[1100px]:grid-cols-[1fr_1.6fr]">
        <x-ui.card data-ranger-patrol-summary class="space-y-3">
            <x-ui.icon name="compass" size="24" class="text-pine" />
            <h2 data-home-patrol-state>Tugas patroli</h2>
            <p data-home-patrol-area class="text-muted">Buka jadwal dan lanjutkan patroli lapangan.</p>
            <x-ui.btn :href="route('ranger.patrols.index')" variant="pri" data-home-patrol-link>Lihat tugas patroli</x-ui.btn>
            <x-ui.btn :href="route('ranger.cases.index')">Lihat tugas kasus insiden</x-ui.btn>
        </x-ui.card>

        <x-card id="antrean-lokal" data-ranger-offline-summary>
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
                <p class="text-xs text-slate-500"><x-ui.skeleton /> Memuat antrean penyimpanan lokal...</p>
            </div>
        </x-card>
        </div>
    </div>
@endsection
