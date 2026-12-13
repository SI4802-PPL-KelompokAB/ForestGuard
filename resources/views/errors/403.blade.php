@extends('layouts.status')

@section('title', 'Akses ditolak')

@section('content')
    <x-ui.pill tone="bad">HTTP 403</x-ui.pill>
    <h1 class="mt-3">Akses ditolak</h1>
    <p class="mt-2">Anda tidak memiliki izin untuk membuka halaman ini.</p>
    <x-ui.btn :href="url('/')" variant="pri" class="mt-5">Kembali</x-ui.btn>
@endsection
