@extends('layouts.landing')

@section('title', 'Panduan komponen ForestGuard')

@section('content')
    <div class="fg-bound space-y-5 py-8">
        <x-ui.page-header title="Panduan komponen" subtitle="Pratinjau lokal komponen antarmuka ForestGuard." />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.kpi label="Kasus aktif" value="0" hot />
            <x-ui.card class="space-y-4">
                <h2>Aksi dan status</h2>
                <x-ui.filter-bar>
                    <x-ui.btn variant="pri">Simpan</x-ui.btn>
                    <x-ui.btn variant="sig">Laporkan kejadian</x-ui.btn>
                    <x-ui.btn variant="bad">Hapus</x-ui.btn>
                </x-ui.filter-bar>
                <x-ui.filter-bar>
                    <x-ui.pill tone="warn">Tertunda</x-ui.pill>
                    <x-ui.pill tone="ok">Tersinkron</x-ui.pill>
                    <x-ui.pill tone="bad">Gagal</x-ui.pill>
                </x-ui.filter-bar>
                <x-ui.type-badge name="Kebakaran hutan" />
                <x-ui.skeleton />
            </x-ui.card>
        </div>
        <x-ui.empty-state title="Belum ada laporan">
            <x-ui.btn :href="route('landing')">Kembali ke beranda</x-ui.btn>
        </x-ui.empty-state>
    </div>
@endsection
