@extends('layouts.app')

@section('title', 'Beranda Ranger')

@section('content')
    <x-card>
        <h1 class="text-xl font-semibold text-forest-900">Beranda Ranger</h1>
        <p class="mt-2 text-sm text-slate-600">Halo, {{ auth()->user()->name }}.</p>
        <div class="mt-3 flex flex-wrap gap-4">
            <a href="{{ route('ranger.patrols.index') }}" class="inline-block text-forest-700 underline">Lihat tugas patroli</a>
            <a href="{{ route('ranger.cases.index') }}" class="inline-block text-forest-700 underline">Lihat tugas kasus insiden</a>
        </div>
    </x-card>
@endsection
