@extends('layouts.app')

@section('title', 'Detail Insiden ' . $incident->code)

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="fg-hero flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <x-ui.contour />
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold text-forest-950">{{ $incident->code }}</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-forest-100 text-forest-800">
                    {{ $incident->caseStatus?->name }}
                </span>
            </div>
            <p class="text-sm text-slate-500">Kawasan: {{ $incident->forestArea?->name }} · Waktu Lapor: {{ $incident->created_at?->format('d M Y, H:i') }} WIB</p>
        </div>
        <a href="{{ route('ranger.cases.index') }}" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50">
            Kembali ke Kasus
        </a>
    </div>

    @if (session('status') || (request()->routeIs('ranger.incidents.show') && $incident->reporter_id === auth()->id()))
        <div class="rounded-xl bg-emerald-50 p-4 border border-emerald-200 text-sm text-emerald-800" role="status">
            {{ session('status', 'Laporan insiden berhasil dikirim.') }}
        </div>
    @endif

    @if ($incident->caseStatus?->name === 'Rejected')
        <x-card class="bg-red-50 border-red-200">
            <h2 class="text-sm font-bold text-red-800">Alasan penolakan</h2>
            <p class="mt-1 whitespace-pre-line text-sm text-red-700">{{ $incident->reject_reason ?: 'Laporan ini belum dapat ditindaklanjuti.' }}</p>
        </x-card>
    @endif

    {{-- Indikator Progres Status --}}
    <x-card>
        <h2 class="text-sm font-semibold text-slate-700 mb-3 uppercase tracking-wider">Tahapan Kasus</h2>
        <x-incident-progress :incident="$incident" />
    </x-card>

    @if ($incident->caseStatus?->name === 'Assigned' && $isAssigned)
        <x-card class="border-orange-200 bg-orange-50">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <p class="text-sm font-bold text-orange-900">Kasus Ditugaskan Kepada Anda</p>
                    <p class="text-xs text-orange-700">Mulai verifikasi lapangan sebelum mengirim hasil investigasi.</p>
                </div>
    {{-- ## [PBI-16] Kartu tombol "Mulai verifikasi lapangan" saat kasus berstatus Assigned --}}
                <form method="POST" action="{{ route('ranger.cases.start-verification', $incident) }}">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-orange-600 text-white font-semibold text-xs rounded-lg hover:bg-orange-700 shadow-sm transition">
                        Mulai verifikasi lapangan
                    </button>
                </form>
            </div>
        </x-card>
    @endif

    {{-- ## [PBI-16] Form Tindakan Ranger: isi hasil investigasi, foto bukti, dan ubah status ke Monitoring --}}
    @if (in_array($incident->caseStatus?->name, ['Investigation/Response', 'Monitoring'], true) && $isAssigned)
        <x-card>
            <h2 class="text-base font-bold text-slate-900 mb-1">Tindakan</h2>
            <p class="text-xs text-slate-500 mb-4">Urutan status dikendalikan sistem dan setiap perubahan tercatat.</p>
            <form method="POST" action="{{ route('ranger.cases.investigation-update', $incident) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <input type="hidden" name="client_uuid" value="{{ old('client_uuid', (string) Illuminate\Support\Str::uuid()) }}">
                <div>
                    <label for="note" class="block text-sm font-semibold text-slate-800">Hasil investigasi <span class="text-red-500">*</span></label>
                    <textarea id="note" name="note" rows="4" maxlength="1000" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Temuan di lokasi, tindakan, kebutuhan dukungan.">{{ old('note') }}</textarea>
                </div>
                <div>
                    <label for="photo" class="block text-sm font-semibold text-slate-800">Foto bukti tambahan (opsional)</label>
                    <p class="text-xs text-slate-500">JPG/JPEG/PNG, maksimal 5 MB.</p>
                    <input id="photo" name="photo" type="file" accept="image/jpeg,image/png" class="mt-2 block w-full text-sm">
                </div>
                <div>
                    <label for="handling_status_id" class="block text-sm font-semibold text-slate-800">Status penanganan</label>
                    <select id="handling_status_id" name="handling_status_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        @foreach ($allowedHandlingStatuses as $status)
                            <option value="{{ $status->id }}" {{ (string) old('handling_status_id', $incident->case_status_id) === (string) $status->id ? 'selected' : '' }}>
                                {{ $status->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="w-full rounded-lg bg-forest-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest-800">
                    Kirim pembaruan
                </button>
            </form>
        </x-card>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="md:col-span-2 space-y-6">
            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-4">Informasi Temuan</h2>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Jenis Insiden</dt>
                        <dd class="mt-1 font-semibold text-slate-800">{{ $incident->incidentType?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Kawasan Hutan</dt>
                        <dd class="mt-1 font-semibold text-slate-800">{{ $incident->forestArea?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Waktu Kejadian</dt>
                        <dd class="mt-1 text-slate-800">{{ $incident->occurred_at?->format('d M Y, H:i') }} WIB</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Koordinat GPS</dt>
                        <dd class="mt-1 font-mono text-xs text-slate-800">{{ $incident->latitude }}, {{ $incident->longitude }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Akurasi GPS</dt>
                        <dd class="mt-1 text-slate-800">{{ $incident->gps_accuracy ? '±'.$incident->gps_accuracy.' m' : '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Pelapor</dt>
                        <dd class="mt-1 text-slate-800">Warga (identitas dirahasiakan)</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Ranger</dt>
                        <dd class="mt-1 text-slate-800">{{ $incident->assignments->pluck('ranger.name')->filter()->join(', ') ?: '-' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Uraian Kejadian</dt>
                        <dd class="mt-1 text-slate-700 bg-slate-50 p-3 rounded-lg border border-slate-100 whitespace-pre-line">{{ $incident->description }}</dd>
                    </div>
                </dl>
            </x-card>

            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-3">Lokasi Kasus</h2>
                <div id="ranger-case-map" class="h-72 w-full rounded-lg border border-slate-200"></div>
                <script id="ranger-case-map-data" type="application/json">@json(['latitude' => $incident->latitude, 'longitude' => $incident->longitude, 'code' => $incident->code])</script>
            </x-card>

            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-3">Foto Bukti</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @forelse ($incident->evidences as $evidence)
                        <div class="overflow-hidden rounded-lg border border-slate-200 bg-slate-100">
                            <img src="{{ route('evidence.show', $evidence) }}" alt="Bukti Foto" class="w-full h-48 object-cover">
                            <div class="p-2 text-xs text-slate-500 bg-white">
                                Diambil: {{ $evidence->captured_at?->format('d M Y, H:i') }} WIB
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Tidak ada berkas bukti foto.</p>
                    @endforelse
                </div>
            </x-card>

            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-4">Pembaruan Investigasi</h2>
                <div class="space-y-4">
                    @forelse ($incident->investigationUpdates->sortByDesc('created_at') as $update)
                        <div class="rounded-xl border border-slate-200 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">{{ $update->ranger?->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $update->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $update->handlingStatus?->name }}</span>
                            </div>
                            @if ($loop->first && $update->ranger_id === auth()->id() && ! session('status'))
                                <p class="mt-2"><x-ui.pill tone="ok">Pembaruan hasil investigasi berhasil dikirim.</x-ui.pill></p>
                            @endif
                            <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $update->note }}</p>
                            @foreach ($update->evidences as $evidence)
                                <img src="{{ route('evidence.show', $evidence) }}" alt="Bukti pembaruan investigasi" class="mt-3 h-40 w-full rounded-lg object-cover sm:w-64">
                            @endforeach
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">Belum ada pembaruan investigasi.</p>
                    @endforelse
                </div>
            </x-card>
        </div>

        <div>
            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-4">Lini Masa Status</h2>
                <x-incident-timeline :histories="$incident->statusHistories->sortByDesc('changed_at')" />
            </x-card>
        </div>
    </div>
</div>
@endsection

