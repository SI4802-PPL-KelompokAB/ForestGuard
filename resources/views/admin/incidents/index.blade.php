@extends('layouts.app')

@section('title', 'Manajemen Kasus Insiden')

@section('content')
<div class="space-y-6">
    <div class="fg-hero flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <x-ui.contour />
        <div>
            <h1 class="text-2xl font-bold text-forest-950">Kasus Insiden Hutan</h1>
            <p class="text-sm text-slate-600">Verifikasi, penugasan, pemantauan, dan penyelesaian laporan ancaman hutan.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-xl bg-emerald-50 p-4 border border-emerald-200 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    {{-- Filter Status Tabs --}}
    <x-ui.tabs aria-label="Filter status kasus">
        <a href="{{ route('admin.incidents.index') }}"
           @if (empty($statusFilter)) aria-current="page" @endif>
            Semua Kasus
        </a>
        <a href="{{ route('admin.incidents.index', ['status' => 'needs-verification']) }}"
           @if ($statusFilter === 'needs-verification') aria-current="page" @endif>
            Perlu verifikasi
        </a>
        @foreach ($statuses as $st)
            <a href="{{ route('admin.incidents.index', ['status' => $st->name]) }}"
           @if ($statusFilter === $st->name) aria-current="page" @endif>
                {{ $st->name }}
            </a>
        @endforeach
    </x-ui.tabs>

    {{-- Tabel Kasus --}}
    <x-card class="overflow-hidden p-0">
        <x-ui.table label="Daftar kasus" class="fg-responsive-table">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600 text-xs uppercase tracking-wider font-semibold">
                    <tr>
                        <th class="px-4 py-3 text-left">Kode</th>
                        <th class="px-4 py-3 text-left">Jenis Insiden</th>
                        <th class="px-4 py-3 text-left">Kawasan</th>
                        <th class="px-4 py-3 text-left">Pelapor</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Waktu Kejadian</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($incidents as $incident)
                        <tr class="hover:bg-slate-50 transition">
                            <td data-label="Kode" class="px-4 py-3 font-mono font-bold text-forest-800">{{ $incident->code }}</td>
                            <td data-label="Jenis insiden" class="px-4 py-3 font-medium text-slate-800">
                                <span class="inline-flex items-center gap-2"><x-ui.type-badge :name="$incident->incidentType?->name ?? 'Insiden'" /> {{ $incident->incidentType?->name }}</span>
                            </td>
                            <td data-label="Kawasan" class="px-4 py-3 text-slate-600">{{ $incident->forestArea?->name }}</td>
                            <td data-label="Pelapor" class="px-4 py-3 text-slate-600">{{ $incident->reporter?->name ?? 'Anonim' }}</td>
                            <td data-label="Status" class="px-4 py-3">
                                <x-ui.pill>{{ $incident->caseStatus?->name }}</x-ui.pill>
                                @if (in_array($incident->caseStatus?->name, \App\Models\Incident::PENDING_VERIFICATION_STATUSES, true))
                                    <span class="text-xs font-semibold text-amber-800">Dugaan</span>
                                @endif
                            </td>
                            <td data-label="Waktu kejadian" class="px-4 py-3 text-slate-500 text-xs">{{ $incident->occurred_at?->format('d M Y, H:i') }}</td>
                            <td data-label="Aksi" class="px-4 py-3 text-right">
                                <a href="{{ route('admin.incidents.show', $incident) }}" class="inline-flex items-center px-3 py-1 text-xs font-semibold text-forest-700 bg-forest-50 border border-forest-200 rounded hover:bg-forest-100">
                                    Buka Kasus
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                                <x-ui.empty-state :title="$statusFilter === 'needs-verification' ? 'Tidak ada laporan yang perlu diverifikasi.' : 'Belum ada laporan insiden yang tercatat.'">
                                    <x-ui.btn :href="route('admin.incidents.index')">Lihat semua kasus</x-ui.btn>
                                </x-ui.empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.table>
        @if ($incidents->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $incidents->links() }}
            </div>
        @endif
    </x-card>
</div>
@endsection

