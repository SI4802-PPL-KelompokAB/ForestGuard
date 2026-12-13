@extends('layouts.app')

@section('title', 'Tugas Kasus Insiden')

@section('content')
    <div class="mb-6 flex items-center gap-3">
        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-forest-700 text-white shadow">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
            </svg>
        </div>
        <div class="fg-hero">
            <x-ui.contour />
            <h1 class="text-xl font-bold text-slate-900">Tugas Kasus Insiden</h1>
            <p class="text-sm text-slate-500">Daftar kasus insiden hutan yang ditugaskan kepada Anda</p>
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($incidents as $incident)
            @php
                $statusName = $incident->caseStatus?->name ?? 'Unknown';
                $badgeClasses = match ($statusName) {
                    'Rejected' => 'bg-red-100 text-red-800',
                    'Resolved' => 'bg-emerald-100 text-emerald-800',
                    default => 'bg-orange-100 text-orange-800',
                };
                $dotClasses = match ($statusName) {
                    'Rejected' => 'bg-red-600',
                    'Resolved' => 'bg-emerald-600',
                    default => 'bg-orange-500',
                };
            @endphp
            <a href="{{ route('ranger.cases.show', $incident) }}"
               class="block rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm transition hover:border-forest-300 hover:shadow-md">
                <div class="flex items-start gap-4">
                    @php
                        $initials = mb_strtoupper(mb_substr($incident->incidentType?->name ?? 'Kasus', 0, 2));
                    @endphp
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-orange-600 text-sm font-bold text-white">
                        {{ $initials }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <h2 class="text-base font-bold text-slate-900">
                                    {{ $incident->incidentType?->name }} · {{ $incident->forestArea?->name }}
                                </h2>
                                <p class="mt-1 line-clamp-1 text-sm text-slate-600">
                                    {{ $incident->description }}
                                </p>
                            </div>

                            <span class="shrink-0 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold {{ $badgeClasses }}">
                                <span class="h-2 w-2 rounded-full {{ $dotClasses }}"></span>
                                {{ $statusName }}
                            </span>
                        </div>

                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                            <span class="font-mono font-semibold text-forest-800">{{ $incident->code }}</span>
                            <span>•</span>
                            <span>{{ $incident->occurred_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</span>
                            @if ($incident->riskLevel)
                                <span>•</span>
                                <span>Risiko: <strong class="text-slate-700">{{ $incident->riskLevel->name }}</strong></span>
                            @endif
                        </div>

                        <div class="mt-3">
                            <x-incident-progress :incident="$incident" />
                        </div>
                    </div>
                </div>
            </a>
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
