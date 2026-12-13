@extends('layouts.app')

@section('title', 'Penugasan & Riwayat Patroli')

@section('content')
    <div class="fg-hero mb-5">
        <x-ui.contour />
        <h1 class="text-xl font-semibold text-forest-900">Penugasan & Riwayat Patroli</h1>
        <p class="text-sm text-slate-500">Kelola penugasan aktif dan audit riwayat patroli seluruh ranger</p>
    </div>

    <div class="grid min-w-0 gap-6 xl:grid-cols-3">
        <x-card class="min-w-0 xl:col-span-2">
            {{-- Status Filter Tabs & Search --}}
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <nav aria-label="Filter status patroli" class="flex flex-wrap gap-1.5" data-admin-patrol-filters>
                    @php
                        $tabs = [
                            ['label' => 'Semua', 'value' => null],
                            ['label' => 'Ditugaskan', 'value' => \App\Enums\PatrolStatus::Assigned->value],
                            ['label' => 'Berlangsung', 'value' => \App\Enums\PatrolStatus::InProgress->value],
                            ['label' => 'Riwayat Selesai', 'value' => \App\Enums\PatrolStatus::Completed->value],
                        ];
                    @endphp
                    @foreach ($tabs as $tab)
                        @php
                            $isActive = $statusFilter === $tab['value'];
                        @endphp
                        <a href="{{ route('admin.patrols.index', array_filter(['status' => $tab['value'], 'forest_area_id' => $forestAreaFilter, 'q' => $search])) }}"
                           class="rounded-full px-3 py-1.5 text-xs font-semibold transition-colors {{ $isActive ? 'bg-forest-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                            {{ $tab['label'] }}
                        </a>
                    @endforeach
                </nav>

                <form method="GET" action="{{ route('admin.patrols.index') }}" class="flex flex-wrap items-center gap-2">
                    @if ($statusFilter)
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    <select id="filter_forest_area_id" name="filter_forest_area_id" aria-label="Filter area hutan" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                        <option value="">Semua area</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}" @selected($forestAreaFilter === $area->id)>{{ $area->name }}</option>
                        @endforeach
                    </select>
                    <input type="search" name="q" value="{{ $search }}" placeholder="Cari kode / ranger..." class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                    <button type="submit" class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100">Filter</button>
                </form>
            </div>

            <x-ui.table label="Daftar patroli" class="fg-responsive-table">
                <table class="w-full text-left text-sm" data-admin-patrol-table>
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="p-2">Kode</th>
                            <th class="p-2">Ranger</th>
                            <th class="p-2">Area</th>
                            <th class="p-2">Jadwal</th>
                            <th class="p-2">Status</th>
                            <th class="p-2">Durasi</th>
                            <th class="p-2">Jarak</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($patrols as $patrol)
                        @php
                            $isCompleted = $patrol->status === \App\Enums\PatrolStatus::Completed;
                            $isInProgress = $patrol->status === \App\Enums\PatrolStatus::InProgress;
                        @endphp
                        <tr class="border-t border-slate-200 hover:bg-slate-50">
                            <td data-label="Kode" class="p-2 font-mono text-xs">
                                <a class="font-semibold text-forest-700 underline" href="{{ route('admin.patrols.show', $patrol) }}">{{ $patrol->code }}</a>
                            </td>
                            <td data-label="Ranger" class="p-2">{{ $patrol->ranger->name }}</td>
                            <td data-label="Area" class="p-2">{{ $patrol->forestArea->name }}</td>
                            <td data-label="Jadwal" class="p-2 whitespace-nowrap">{{ $patrol->scheduled_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                            <td data-label="Status" class="p-2">
                                @if ($isCompleted)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Selesai</span>
                                @elseif ($isInProgress)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Berlangsung</span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Ditugaskan</span>
                                @endif
                            </td>
                            <td data-label="Durasi" class="p-2 whitespace-nowrap text-xs text-slate-600">{{ $patrol->formattedDuration() }}</td>
                            <td data-label="Jarak" class="p-2 whitespace-nowrap font-medium text-slate-700">
                                {{ $patrol->total_distance_km === null ? ($isCompleted ? '0,0 km' : '—') : $patrol->formattedDistanceKm() }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-4 text-center text-slate-500">
                                @if ($statusFilter || $forestAreaFilter || $search !== '')
                                    Tidak ada data patroli yang sesuai dengan filter.
                                @else
                                    Belum ada penugasan patroli.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </x-ui.table>
            <div class="mt-4">{{ $patrols->links() }}</div>
        </x-card>
        <x-card>
            <h2 class="mb-4 font-semibold">Penugasan patroli baru</h2>
            @if ($rangers->isEmpty())
                <p>Belum ada Ranger aktif. <a class="underline" href="{{ route('admin.users.index') }}">Kelola pengguna</a>.</p>
            @endif
            @if ($areas->isEmpty())<p>Belum ada area hutan tersedia.</p>@endif
            <form method="POST" action="{{ route('admin.patrols.store') }}" data-patrol-assignment class="space-y-4">
                @csrf
                <div>
                    <label for="ranger_id" class="block text-sm font-medium">Ranger</label>
                    <select id="ranger_id" name="ranger_id" required aria-describedby="ranger_id-error" class="w-full rounded-lg border border-slate-300 p-2">
                        <option value="">Pilih Ranger</option>
                        @foreach ($rangers as $ranger)<option value="{{ $ranger->id }}" @selected(old('ranger_id') == $ranger->id)>{{ $ranger->name }}</option>@endforeach
                    </select>
                    @error('ranger_id')<p id="ranger_id-error" class="text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="forest_area_id" class="block text-sm font-medium">Area hutan</label>
                    <select id="forest_area_id" name="forest_area_id" required aria-describedby="forest_area_id-error" class="w-full rounded-lg border border-slate-300 p-2">
                        <option value="">Pilih area</option>
                        @foreach ($areas as $area)<option value="{{ $area->id }}" data-checkpoints-url="{{ route('admin.patrols.checkpoints', $area) }}" @selected(old('forest_area_id') == $area->id)>{{ $area->name }}</option>@endforeach
                    </select>
                    @error('forest_area_id')<p id="forest_area_id-error" class="text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <x-input name="scheduled_at" type="datetime-local" label="Jadwal ({{ config('app.timezone') }})" required aria-describedby="scheduled_at-error" />
                @error('scheduled_at')<p id="scheduled_at-error" class="text-sm text-red-700">{{ $message }}</p>@enderror
                <fieldset aria-describedby="checkpoint_ids-error">
                    <legend class="text-sm font-medium">Checkpoint wajib kunjung</legend>
                    <div data-checkpoints class="space-y-2 py-2">
                        @forelse ($checkpoints as $checkpoint)
                            <label class="flex items-start gap-2"><input type="checkbox" name="checkpoint_ids[]" value="{{ $checkpoint->id }}" @checked(in_array($checkpoint->id, (array) old('checkpoint_ids', [])))><span>{{ $loop->iteration }}. {{ $checkpoint->code }} — {{ $checkpoint->name }}</span></label>
                        @empty
                            <p>Pilih area dengan checkpoint tersedia.</p>
                        @endforelse
                    </div>
                    <p data-checkpoint-state role="status" class="text-sm"></p>
                    <p id="checkpoint_ids-error" class="text-sm text-red-700">{{ $errors->first('checkpoint_ids') ?: $errors->first('checkpoint_ids.*') }}</p>
                </fieldset>
                <x-button data-assign-submit :disabled="$rangers->isEmpty() || $areas->isEmpty() || $checkpoints->isEmpty()">Tugaskan patroli</x-button>
            </form>
        </x-card>
    </div>
@endsection
