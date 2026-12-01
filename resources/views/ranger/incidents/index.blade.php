@extends('layouts.app')

@section('title', 'Tugas Kasus Insiden')

@section('content')
    <div class="mb-6 flex items-center gap-3">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-forest-700 text-white shadow">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
            </svg>
        </div>
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tugas Kasus Insiden</h1>
            <p class="text-sm text-slate-500">Daftar kasus insiden hutan yang ditugaskan kepada Anda</p>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($incidents as $incident)
            <div class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-forest-300 hover:shadow-md">
                <div class="space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-mono text-xs font-bold text-forest-800">{{ $incident->code }}</p>
                        <span class="inline-flex items-center rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800">
                            {{ $incident->caseStatus?->name }}
                        </span>
                    </div>

                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ $incident->incidentType?->name }}</h2>
                        <p class="text-sm text-slate-600">{{ $incident->forestArea?->name }}</p>
                    </div>

                    <div class="space-y-1 text-xs text-slate-500">
                        @if ($incident->riskLevel)
                            <p>Risiko: <span class="font-semibold text-slate-700">{{ $incident->riskLevel->name }}</span></p>
                        @endif
                        <p>Kejadian: {{ $incident->occurred_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</p>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-slate-100">
                    <a href="{{ route('ranger.incidents.show', $incident) }}"
                       class="inline-flex w-full items-center justify-center rounded-lg bg-forest-700 px-4 py-2 text-xs font-semibold text-white hover:bg-forest-800 transition">
                        Lihat Detail Kasus
                    </a>
                </div>
            </div>
        @empty
            <div class="sm:col-span-2 xl:col-span-3 rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center">
                <p class="text-sm text-slate-500">Belum ada kasus insiden yang ditugaskan kepada Anda.</p>
            </div>
        @endforelse
    </div>

    @if ($incidents->hasPages())
        <div class="mt-6">
            {{ $incidents->links() }}
        </div>
    @endif
@endsection
