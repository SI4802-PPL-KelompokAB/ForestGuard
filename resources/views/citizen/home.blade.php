@extends('layouts.app')

@section('title', 'Laporan Saya')

@section('content')
<div class="mx-auto max-w-7xl space-y-6">
    <x-ui.page-header title="Laporan saya" :subtitle="'Halo, '.$firstName.'. Pantau laporan Anda atau laporkan dugaan ancaman hutan.'">
        @if ($canCreateIncident)
            <x-slot:actions>
                <x-ui.btn :href="route('citizen.incidents.create')" variant="sig" size="lg">
                    <x-ui.icon name="plus" size="18" /> Laporkan kejadian
                </x-ui.btn>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="Ringkasan laporan">
        <x-ui.kpi label="Laporan terkirim" :value="$totalReports" />
        <x-ui.kpi label="Sedang diproses" :value="$processingReports" />
        <x-ui.kpi label="Selesai ditangani" :value="$resolvedReports" />
    </section>

    <section class="space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-900">Riwayat laporan</h2>
            <span class="text-sm text-slate-500">{{ $incidents->total() }} laporan</span>
        </div>

        <div class="space-y-3">
            @forelse ($incidents as $report)
                @php
                    $incident = $report['incident'];
                    $badgeClasses = match ($report['currentStatus']) {
                        'Rejected' => 'bg-red-100 text-red-800',
                        'Resolved' => 'bg-emerald-100 text-emerald-800',
                        default => 'bg-orange-100 text-orange-800',
                    };
                @endphp
                <a href="{{ route('citizen.incidents.show', $incident) }}"
                   class="block rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-forest-600 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-forest-600 sm:p-5">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex min-w-0 gap-3">
                            <x-ui.type-badge :name="$incident->incidentType?->name ?? 'Laporan insiden'" />
                            <div class="min-w-0">
                                <h3 class="font-semibold text-slate-900">
                                    {{ $incident->incidentType?->name ?? 'Laporan insiden' }}
                                    @if ($incident->forestArea?->name)
                                        <span class="font-normal text-slate-500">· {{ $incident->forestArea->name }}</span>
                                    @endif
                                </h3>
                                <p class="mt-1 line-clamp-2 text-sm leading-5 text-slate-600">{{ \Illuminate\Support\Str::limit($incident->description, 160) }}</p>
                                <p class="mt-2 font-mono text-xs text-slate-500">
                                    {{ $incident->code }}
                                    <span class="px-1">·</span>
                                    {{ $incident->created_at?->timezone('Asia/Jakarta')->translatedFormat('j M Y, H:i') }}
                                </p>
                            </div>
                        </div>
                        <span class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-full px-2.5 py-1 text-xs font-medium {{ $badgeClasses }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-current"></span>
                            {{ $report['currentStatus'] }}
                        </span>
                    </div>

                    <div class="mt-4 space-y-2 border-t border-slate-100 pt-4">
                        <x-ui.stepper :status="$report['currentStatus']" compact />
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-semibold text-slate-800">
                                {{ $report['isRejected'] ? 'Ditolak' : $report['currentStatus'] }}
                            </span>
                            @if ($report['nextStatus'])
                                <span class="text-slate-500">Berikutnya: {{ $report['nextStatus'] }}</span>
                            @elseif ($report['currentStatus'] === 'Resolved')
                                <span class="font-medium text-forest-700">Kasus selesai</span>
                            @endif
                        </div>
                    </div>
                </a>
            @empty
                <x-ui.empty-state title="Belum ada laporan">
                    <p>Laporan yang Anda kirim akan muncul di halaman ini.</p>
                    @if ($canCreateIncident)
                        <x-ui.btn :href="route('citizen.incidents.create')" variant="pri">Buat laporan pertama</x-ui.btn>
                    @endif
                </x-ui.empty-state>
            @endforelse
        </div>

        @if ($incidents->hasPages())
            <div class="pt-2">
                {{ $incidents->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
