@extends('layouts.app')

@section('title', 'Kelola Kasus ' . $incident->code)

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    {{-- Header --}}
    <div class="fg-hero flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <x-ui.contour />
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-forest-950">{{ $incident->code }}</h1>
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-800">
                    Status: {{ $incident->caseStatus?->name }}
                </span>
                @if (in_array($incident->caseStatus?->name, \App\Models\Incident::PENDING_VERIFICATION_STATUSES, true))
                    <span dusk="suspected-status" class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Dugaan</span>
                @elseif ($incident->caseStatus?->name === 'Rejected')
                    <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">Ditolak</span>
                @endif
                @if ($incident->riskLevel)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                        Risiko: {{ $incident->riskLevel->name }}
                    </span>
                @endif
            </div>
            <p class="text-sm text-slate-500 mt-1">
                Kawasan: <strong>{{ $incident->forestArea?->name }}</strong> · Pelapor: {{ $incident->reporter?->name ?? 'Anonim' }} ({{ $incident->reporter?->email }})
            </p>
        </div>
        <a href="{{ route('admin.incidents.index') }}" class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50">
            Kembali ke Daftar Kasus
        </a>
    </div>

    @if (session('status'))
        <div class="rounded-xl bg-emerald-50 p-4 border border-emerald-200 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg bg-red-50 p-4 border border-red-200">
            <h2 class="text-sm font-semibold text-red-800">Gagal memperbarui status:</h2>
            <ul class="mt-2 list-disc list-inside text-xs text-red-700 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Indikator Progres Status --}}
    <x-card>
        <h2 class="text-sm font-semibold text-slate-700 mb-3 uppercase tracking-wider">Tahapan Kasus</h2>
        <x-incident-progress :incident="$incident" />
    </x-card>

    {{-- KONTROL AKSI PERUBAHAN STATUS (STATE MACHINE) --}}
    @php
        $currentStatusName = $incident->caseStatus?->name;
    @endphp

    @if ($currentStatusName === 'Reported')
        <x-card class="bg-amber-50 border-amber-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-amber-900">Kasus Baru Membutuhkan Verifikasi</h3>
                    <p class="text-xs text-amber-700">Mulai proses peninjauan bukti dan lokasi untuk memeriksa kebenaran laporan.</p>
                </div>
                <form method="POST" action="{{ route('admin.incidents.update-status', $incident) }}" data-verification-form>
                    @csrf
                    <input type="hidden" name="to_status" value="Under Verification">
                    <button type="submit" class="px-4 py-2 bg-amber-600 text-white font-semibold text-xs rounded-lg hover:bg-amber-700 shadow-sm transition">
                        Mulai Verifikasi Kasus
                    </button>
                </form>
            </div>
        </x-card>
    @elseif ($currentStatusName === 'Under Verification')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            {{-- Form Terverifikasi --}}
            <x-card class="border-blue-200 bg-blue-50/50">
                <h3 class="text-sm font-bold text-blue-950 mb-2">Terverifikasi</h3>
                @if ($riskLevels->isEmpty())
                    <p class="text-xs text-slate-700 mb-3">Belum ada tingkat risiko aktif. Aktifkan tingkat risiko di Data Master untuk memverifikasi laporan.</p>
                @endif
                <form method="POST" action="{{ route('admin.incidents.update-status', $incident) }}" class="space-y-3" data-verification-form>
                    @csrf
                    <input type="hidden" name="to_status" value="Verified">
                    <input type="hidden" name="risk_snapshot" value="{{ $riskSnapshot }}">
                    <div>
                        <label for="risk_level_id" class="block text-xs font-semibold text-slate-700 mb-1">Tingkat Risiko <span class="text-red-500">*</span></label>
                        <select name="risk_level_id" id="risk_level_id" class="w-full text-xs rounded-lg border-slate-300" required @disabled($riskLevels->isEmpty())>
                            <option value="">-- Pilih Tingkat Risiko --</option>
                            @foreach ($riskLevels as $rl)
                                <option value="{{ $rl->id }}" {{ old('risk_level_id') == $rl->id ? 'selected' : '' }}>
                                    {{ $rl->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('risk_level_id')
                            <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="note" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Verifikasi</label>
                        <input type="text" name="note" id="note" value="{{ old('note') }}" maxlength="1000" class="w-full text-xs rounded-lg border-slate-300">
                    </div>
                    <button type="submit" @disabled($riskLevels->isEmpty()) class="w-full py-2 bg-blue-600 text-white font-semibold text-xs rounded-lg hover:bg-blue-700 disabled:opacity-50 transition">
                        Verifikasi Laporan
                    </button>
                </form>
            </x-card>

            {{-- Form Tolak Laporan --}}
            <x-card class="border-red-200 bg-red-50/50">
                <h3 class="text-sm font-bold text-red-950 mb-2">Tolak laporan</h3>
                <p class="text-xs text-slate-600 mb-3">Alasan penolakan akan ditampilkan kepada pelapor.</p>
                <form method="POST" action="{{ route('admin.incidents.update-status', $incident) }}" class="space-y-3" data-verification-form>
                    @csrf
                    <input type="hidden" name="to_status" value="Rejected">
                    <div>
                        <label for="reject_reason" class="block text-xs font-semibold text-slate-700 mb-1">Alasan Penolakan <span class="text-red-500">*</span> (min 10 karakter)</label>
                        <textarea name="reject_reason" id="reject_reason" rows="3" minlength="10" maxlength="1000" class="w-full text-xs rounded-lg border-slate-300" required>{{ old('reject_reason') }}</textarea>
                        @error('reject_reason')
                            <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="w-full py-2 bg-red-600 text-white font-semibold text-xs rounded-lg hover:bg-red-700 transition">
                        Tolak Laporan Ini
                    </button>
                </form>
            </x-card>
        </div>
    {{-- ## [PBI-14] Kotak Penugasan Ranger: hanya muncul jika kasus berstatus Verified --}}
    @elseif ($currentStatusName === 'Verified')
        <x-card class="border-blue-200 bg-blue-50/50">
            <h3 class="text-sm font-bold text-blue-950 mb-1">Penugasan Ranger</h3>
            <p class="text-xs text-slate-600 mb-3">Pilih satu atau lebih Ranger aktif untuk menangani kasus yang telah terverifikasi ini.</p>

            @if ($activeRangers->isEmpty())
                <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-3 mb-3">
                    Belum ada Ranger aktif yang tersedia untuk ditugaskan.
                </p>
                <button type="button" disabled class="px-5 py-2 bg-blue-600 text-white font-semibold text-xs rounded-lg opacity-50 cursor-not-allowed">
                    Tugaskan Ranger
                </button>
            @else
                <form method="POST" action="{{ route('admin.incidents.assign', $incident) }}" class="space-y-4">
                    @csrf
                    <div>
                        <p class="block text-xs font-semibold text-slate-700 mb-2">Pilih Ranger Aktif <span class="text-red-500">*</span></p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-56 overflow-y-auto p-1">
                            @foreach ($activeRangers as $ranger)
                                <label class="flex items-start gap-2.5 p-2.5 rounded-lg border border-slate-200 bg-white hover:border-blue-300 cursor-pointer">
                                    <input type="checkbox"
                                           name="ranger_ids[]"
                                           value="{{ $ranger->id }}"
                                           @checked(in_array($ranger->id, old('ranger_ids', [])))
                                           class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    <span class="text-xs">
                                        <span class="block font-semibold text-slate-800">{{ $ranger->name }}</span>
                                        <span class="block text-slate-500">{{ $ranger->email }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('ranger_ids')
                            <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                        @enderror
                        @error('ranger_ids.*')
                            <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="assign_note" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Penugasan (Opsional)</label>
                        <input type="text" name="note" id="assign_note" value="{{ old('note') }}" maxlength="1000" placeholder="Instruksi singkat untuk tim Ranger..." class="w-full text-xs rounded-lg border-slate-300">
                        @error('note')
                            <p class="mt-1 text-xs text-red-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="px-5 py-2 bg-blue-600 text-white font-semibold text-xs rounded-lg hover:bg-blue-700 shadow-sm transition">
                        Tugaskan Ranger
                    </button>
                </form>
            @endif
        </x-card>
    {{-- ## [PBI-16] Tombol Admin untuk memindahkan kasus dari Investigation/Response ke tahap Monitoring --}}
    @elseif ($currentStatusName === 'Investigation/Response')
        <x-card class="bg-purple-50 border-purple-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-purple-900">Tahap Investigasi Lapangan Selesai?</h3>
                    <p class="text-xs text-purple-700">Pindahkan status ke tahap Monitoring untuk pemantauan hasil penanganan.</p>
                </div>
                <form method="POST" action="{{ route('admin.incidents.update-status', $incident) }}">
                    @csrf
                    <input type="hidden" name="to_status" value="Monitoring">
                    <button type="submit" class="px-4 py-2 bg-purple-600 text-white font-semibold text-xs rounded-lg hover:bg-purple-700 transition">
                        Pindahkan ke Monitoring
                    </button>
                </form>
            </div>
        </x-card>
    {{-- ## [PBI-16] Form penutupan kasus (Monitoring -> Resolved) dengan catatan penyelesaian minimal 10 karakter --}}
    @elseif ($currentStatusName === 'Monitoring')
        <x-card class="bg-emerald-50 border-emerald-200">
            <h3 class="text-sm font-bold text-emerald-950 mb-2">Tutup & Selesaikan Kasus (Resolved)</h3>
            <p class="text-xs text-slate-600 mb-3">Tutup kasus ini jika ancaman telah tertangani dan masa pemantauan telah selesai.</p>
            <form method="POST" action="{{ route('admin.incidents.update-status', $incident) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="to_status" value="Resolved">
                <div>
                    <label for="resolution_note" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Penyelesaian Kasus <span class="text-red-500">*</span> (min 10 karakter)</label>
                    <textarea name="resolution_note" id="resolution_note" rows="3" placeholder="Tuliskan ringkasan hasil penyelesaian kasus..." class="w-full text-xs rounded-lg border-slate-300" required>{{ old('resolution_note') }}</textarea>
                </div>
                <button type="submit" class="px-6 py-2 bg-emerald-700 text-white font-semibold text-xs rounded-lg hover:bg-emerald-800 transition">
                    Selesaikan dan Tutup Kasus
                </button>
            </form>
        </x-card>
    @endif

    {{-- Detail & Timeline --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="md:col-span-2 space-y-6">
            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-4">Informasi Kasus</h2>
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
                        <dd class="mt-1 font-mono text-xs text-slate-800">
                            @if ($incident->latitude !== null && $incident->longitude !== null)
                                {{ $incident->latitude }}, {{ $incident->longitude }}
                            @else
                                Koordinat lokasi tidak tersedia.
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Waktu Pelaporan</dt>
                        <dd class="mt-1 text-slate-800">{{ $incident->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500 uppercase tracking-wider">Uraian Kejadian</dt>
                        <dd class="mt-1 text-slate-700 bg-slate-50 p-3 rounded-lg border border-slate-100 whitespace-pre-line">{{ $incident->description }}</dd>
                    </div>
                    @if ($incident->reject_reason)
                        <div class="sm:col-span-2 p-3 bg-red-50 border border-red-200 rounded-lg">
                            <dt class="text-xs font-bold text-red-800 uppercase tracking-wider">Alasan Penolakan</dt>
                            <dd class="mt-1 text-sm text-red-700">{{ $incident->reject_reason }}</dd>
                        </div>
                    @endif
                    @if ($incident->resolution_note)
                        <div class="sm:col-span-2 p-3 bg-emerald-50 border border-emerald-200 rounded-lg">
                            <dt class="text-xs font-bold text-emerald-800 uppercase tracking-wider">Catatan Penyelesaian</dt>
                            <dd class="mt-1 text-sm text-emerald-700">{{ $incident->resolution_note }}</dd>
                            <p class="text-xs text-emerald-600 mt-1">Ditutup pada: {{ $incident->resolved_at?->format('d M Y, H:i') }} WIB</p>
                        </div>
                    @endif
                </dl>
            </x-card>

            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-3">Foto Bukti</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @forelse ($incident->evidences as $evidence)
                        <div class="overflow-hidden rounded-lg border border-slate-200 bg-slate-100">
                            <img src="{{ route('evidence.show', $evidence) }}" alt="Bukti Foto" class="w-full h-48 object-cover"
                                 onerror="this.hidden = true; this.nextElementSibling.hidden = false;">
                            <p class="p-3 text-sm text-slate-600" hidden>Foto bukti tidak dapat dimuat.</p>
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
                <h2 class="text-base font-bold text-slate-900 mb-3">Pembaruan Investigasi Ranger</h2>
                <div class="space-y-4">
                    @forelse ($incident->investigationUpdates->sortByDesc('created_at') as $update)
                        <article class="rounded-xl border border-slate-200 p-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">{{ $update->ranger?->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $update->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</p>
                                </div>
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $update->handlingStatus?->name }}</span>
                            </div>
                            <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $update->note }}</p>
                            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                @foreach ($update->evidences as $evidence)
                                    <div class="overflow-hidden rounded-lg border border-slate-200 bg-slate-100">
                                        <img src="{{ route('evidence.show', $evidence) }}" alt="Bukti pembaruan investigasi" class="h-48 w-full object-cover"
                                             onerror="this.hidden = true; this.nextElementSibling.hidden = false;">
                                        <p class="p-3 text-sm text-slate-600" hidden>Foto bukti tidak dapat dimuat.</p>
                                        <p class="bg-white p-2 text-xs text-slate-500">{{ basename($evidence->file_path) }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    @empty
                        <p class="text-sm text-slate-500">Belum ada pembaruan investigasi Ranger.</p>
                    @endforelse
                </div>
            </x-card>
        </div>

        <div class="space-y-6">
            @if ($incident->assignments->isNotEmpty())
                <x-card>
                    <h2 class="text-base font-bold text-slate-900 mb-3">Ranger Ditugaskan</h2>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @foreach ($incident->assignments as $assignment)
                            <li class="py-2.5 first:pt-0 last:pb-0">
                                <p class="font-semibold text-slate-800">{{ $assignment->ranger?->name ?? 'Ranger' }}</p>
                                <p class="text-xs text-slate-500">
                                    Ditugaskan {{ $assignment->assigned_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    @if ($assignment->assignedBy)
                                        oleh {{ $assignment->assignedBy->name }}
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            <x-card>
                <h2 class="text-base font-bold text-slate-900 mb-4">Lini Masa Riwayat Kasus</h2>
                <x-incident-timeline :histories="$incident->statusHistories->sortByDesc('changed_at')" />
            </x-card>
        </div>
    </div>
</div>
<script>
    const verificationForms = document.querySelectorAll('[data-verification-form]');
    verificationForms.forEach(form => form.addEventListener('submit', event => {
        verificationForms.forEach(otherForm => {
            otherForm.querySelector('button[type="submit"]').disabled = true;
        });
        event.submitter.textContent = 'Menyimpan…';
    }));
</script>
@endsection

