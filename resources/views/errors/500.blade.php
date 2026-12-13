@extends('layouts.status')

@section('title', 'Terjadi gangguan')

@section('content')
    <x-ui.pill tone="bad">HTTP 500</x-ui.pill>
    <h1 class="mt-3">Terjadi gangguan</h1>
    <p class="mt-2">Coba buka kembali halaman atau kembali ke beranda ForestGuard.</p>
    <x-ui.btn :href="url('/')" variant="pri" class="mt-5">Kembali ke beranda</x-ui.btn>
@endsection
