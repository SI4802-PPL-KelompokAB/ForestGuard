@extends('layouts.status')

@section('title', 'Halaman tidak ditemukan')

@section('content')
    <x-ui.pill tone="warn">HTTP 404</x-ui.pill>
    <h1 class="mt-3">Halaman tidak ditemukan</h1>
    <p class="mt-2">Periksa alamat halaman atau kembali ke beranda ForestGuard.</p>
    <x-ui.btn :href="url('/')" variant="pri" class="mt-5">Kembali ke beranda</x-ui.btn>
@endsection
