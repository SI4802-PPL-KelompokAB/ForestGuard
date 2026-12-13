@extends('layouts.status')

@section('title', 'Mode Offline - ForestGuard')

@section('content')
    <x-ui.pill tone="warn">Offline · Halaman Belum Tersimpan</x-ui.pill>
    <h1 class="mt-3">Koneksi Internet Tidak Tersedia</h1>
    <p class="mt-2">Halaman ini belum tersimpan di perangkat. Anda tetap dapat membuka halaman Ranger yang sudah disimpan saat terhubung.</p>
    <div class="mt-5 grid gap-2">
        <x-ui.btn :href="route('ranger.patrols.index')" variant="pri">Buka Daftar Patroli</x-ui.btn>
        <x-ui.btn :href="route('ranger.incidents.create')">Buat Laporan Insiden Offline</x-ui.btn>
        <x-ui.btn :href="route('ranger.home')">Kembali ke Beranda Ranger</x-ui.btn>
        <x-ui.btn onclick="window.location.reload()">Coba Muat Ulang</x-ui.btn>
    </div>
@endsection
