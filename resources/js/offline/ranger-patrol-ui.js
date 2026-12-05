import { OBSERVATION_CATEGORIES } from './repository';

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatLocalTimestamp(isoString) {
    if (!isoString) return '';
    try {
        return new Date(isoString).toLocaleString('id-ID');
    } catch {
        return isoString;
    }
}

export function ensurePendingBadge(container, label = 'Tersimpan di perangkat (tertunda)') {
    if (!container) return;
    let badge = container.parentElement?.querySelector('[data-offline-pending-badge]');
    if (!badge) {
        badge = document.createElement('span');
        badge.setAttribute('data-offline-pending-badge', 'true');
        badge.className = 'inline-flex items-center rounded-full border border-amber-300 bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900';
        container.insertAdjacentElement('afterend', badge);
    }
    badge.textContent = label;
}

export function updatePatrolStatusBadge(status, isPendingOffline = false) {
    const badge = document.querySelector('[data-patrol-status-badge]');
    if (!badge) return;

    if (status === 'Berlangsung') {
        badge.className = 'inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-700';
        badge.innerHTML = '<span class="h-2 w-2 animate-pulse rounded-full bg-emerald-500"></span><strong>Berlangsung</strong>';
    } else if (status === 'Selesai') {
        badge.className = 'inline-flex shrink-0 items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-500';
        badge.innerHTML = '<strong>Selesai</strong>';
    } else {
        badge.className = 'inline-flex shrink-0 items-center gap-1.5 rounded-full bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-700';
        badge.innerHTML = '<strong>Ditugaskan</strong>';
    }

    if (isPendingOffline) {
        ensurePendingBadge(badge);
    }
}

export function recalculateCheckpointCounts() {
    const items = Array.from(document.querySelectorAll('[data-checkpoints-card] li[data-checkpoint-id]'));
    if (items.length === 0) return { visited: 0, total: 0, unvisited: 0 };

    const visited = items.filter((li) => li.dataset.visited === 'true').length;
    const total = items.length;
    const unvisited = Math.max(0, total - visited);

    const progress = document.querySelector('[data-checkpoint-progress]');
    if (progress) progress.textContent = `${visited}/${total} dikunjungi`;

    const kpi = document.querySelector('[data-patrol-checkpoint-kpi]');
    if (kpi) kpi.textContent = `${visited}/${total}`;

    const unvisitedEl = document.querySelector('[data-unvisited-count]');
    if (unvisitedEl) unvisitedEl.textContent = `${unvisited} checkpoint`;

    return { visited, total, unvisited };
}

export function applyCheckpointVisitUI(li, record) {
    if (!li || !record) return;

    li.dataset.visited = 'true';
    li.querySelector('[data-checkpoint-form]')?.remove();

    const detailBox = li.querySelector('div.min-w-0');
    if (detailBox) {
        const name = escapeHtml(li.dataset.checkpointName || record.checkpoint_name || '');
        const code = escapeHtml(li.dataset.checkpointCode || record.checkpoint_code || '');
        const visitedText = formatLocalTimestamp(record.visited_at);
        detailBox.innerHTML = `
            <p class="text-sm font-medium text-slate-800">${name}</p>
            <p class="text-xs text-slate-500">${code}</p>
            <p class="text-xs text-emerald-700">Sudah dikunjungi · ${escapeHtml(visitedText)}</p>
            <p class="break-words text-xs text-slate-500">GPS kunjungan: ${escapeHtml(record.latitude)}, ${escapeHtml(record.longitude)}</p>
            <span data-offline-pending-badge class="mt-1 inline-flex items-center rounded-full border border-amber-300 bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900">Tersimpan di perangkat (tertunda)</span>
        `;
    }

    recalculateCheckpointCounts();
}

export function ensureCheckpointFormsVisible() {
    document.querySelectorAll('[data-checkpoints-card] li[data-checkpoint-id]').forEach((li) => {
        if (li.dataset.visited === 'true' || li.querySelector('[data-checkpoint-form]')) {
            return;
        }
        const visitUrl = li.dataset.visitUrl || '#';
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = visitUrl;
        form.setAttribute('data-checkpoint-form', '');
        form.innerHTML = '<button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-forest-700 px-4 py-2 text-sm font-semibold text-white hover:bg-forest-800">Catat</button>';
        li.appendChild(form);
    });
}

export function removeCheckpointForms() {
    document.querySelectorAll('[data-checkpoint-form]').forEach((form) => form.remove());
}

export function ensureObservationFormVisible() {
    const fieldRecording = document.querySelector('[data-field-recording]');
    if (!fieldRecording || fieldRecording.querySelector('[data-observation-details]')) {
        return;
    }

    const storeUrl = fieldRecording.dataset.observationStoreUrl || '#';
    const uuid = window.ForestGuardOffline?.generateUuid?.() || crypto.randomUUID();
    const details = document.createElement('details');
    details.setAttribute('data-observation-details', '');
    details.className = 'rounded-xl border border-slate-200 p-4';

    const categoryOptions = OBSERVATION_CATEGORIES.map(
        (cat) => `<option value="${escapeHtml(cat)}">${escapeHtml(cat)}</option>`,
    ).join('');

    details.innerHTML = `
        <summary class="cursor-pointer py-2 text-sm font-semibold text-forest-800">Tambah observasi</summary>
        <form method="POST" action="${escapeHtml(storeUrl)}" enctype="multipart/form-data" data-observation-form novalidate class="mt-4 space-y-4">
            <input type="hidden" name="client_uuid" value="${escapeHtml(uuid)}">
            <input type="hidden" name="location_recorded_at">
            <div>
                <label for="observation-category" class="block text-sm font-medium text-slate-700">Kategori</label>
                <select id="observation-category" name="category" required class="mt-1 w-full rounded-lg border border-slate-300 p-3 text-sm">
                    ${categoryOptions}
                </select>
            </div>
            <div>
                <label for="observation-description" class="block text-sm font-medium text-slate-700">Catatan (minimal 5 karakter setelah trim)</label>
                <textarea id="observation-description" name="description" rows="4" required minlength="5" class="mt-1 w-full rounded-lg border border-slate-300 p-3 text-sm"></textarea>
            </div>
            <p data-observation-location class="break-words text-xs text-slate-600">Belum ada lokasi yang dipilih.</p>
            <div class="location-picker rounded-xl border border-slate-200 bg-slate-50 p-4" data-location-picker data-default-lat="-6.917464" data-default-lng="107.619123">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="min-w-0 text-sm font-semibold text-slate-800">Titik Koordinat Observasi <span class="text-red-500">*</span></span>
                    <button type="button" data-location-btn-get class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-forest-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-forest-800">
                        Ambil Lokasi Saat Ini
                    </button>
                </div>
                <div class="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div data-location-map class="w-full" style="height: 18rem; min-height: 18rem;"></div>
                </div>
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Latitude</label>
                        <input type="number" step="any" name="latitude" data-location-lat placeholder="-6.7574000" class="w-full rounded-lg border-slate-300 text-sm shadow-sm">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Longitude</label>
                        <input type="number" step="any" name="longitude" data-location-lng placeholder="107.6199200" class="w-full rounded-lg border-slate-300 text-sm shadow-sm">
                    </div>
                </div>
                <p data-location-status class="mt-2 text-xs text-slate-500">Pilih lokasi dengan pin pada peta atau ambil lokasi perangkat.</p>
            </div>
            <div>
                <label for="observation-photo_file" class="block text-sm font-medium text-slate-700">Foto observasi (opsional)</label>
                <input type="file" id="observation-photo_file" name="photo" accept="image/jpeg,image/png" class="mt-1 block w-full text-sm text-slate-600">
            </div>
            <button type="submit" data-observation-submit class="inline-flex min-h-11 items-center justify-center rounded-lg bg-forest-700 px-4 py-2 text-sm font-semibold text-white hover:bg-forest-800">
                Simpan observasi
            </button>
        </form>
    `;

    fieldRecording.appendChild(details);

    const picker = details.querySelector('[data-location-picker]');
    if (picker && typeof window.ForestGuardInitLocationPicker === 'function') {
        window.ForestGuardInitLocationPicker(picker);
    }
}

export function prependOfflineObservationUI(obs) {
    const list = document.querySelector('[data-observations-list]');
    if (!list || !obs) return;

    if (list.querySelector(`[data-offline-observation-uuid="${obs.client_uuid}"]`)) {
        return;
    }

    const emptyNotice = Array.from(list.children).find((el) => el.tagName === 'P' && el.textContent.includes('Belum ada observasi lapangan'));
    emptyNotice?.remove();

    const article = document.createElement('article');
    article.setAttribute('data-offline-observation-uuid', obs.client_uuid);
    article.className = 'space-y-2 rounded-xl border border-amber-200 bg-amber-50/40 p-4';

    let evidenceHtml = '';
    if (obs.evidence?.blob) {
        const previewUrl = URL.createObjectURL(obs.evidence.blob);
        evidenceHtml = `<img src="${escapeHtml(previewUrl)}" alt="Foto observasi offline" class="max-h-64 rounded-lg object-contain">`;
    }

    article.innerHTML = `
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold text-forest-800">${escapeHtml(obs.category)}</h3>
            <span data-offline-pending-badge class="inline-flex items-center rounded-full border border-amber-300 bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-900">Tersimpan di perangkat (tertunda)</span>
        </div>
        <p class="whitespace-pre-wrap break-words text-sm text-slate-800">${escapeHtml(obs.description)}</p>
        <p class="text-xs text-slate-500">Waktu observasi: ${escapeHtml(formatLocalTimestamp(obs.observed_at))}</p>
        <p class="break-words text-xs text-slate-500">Lokasi GPS: ${escapeHtml(obs.latitude)}, ${escapeHtml(obs.longitude)}</p>
        <p class="text-xs text-slate-500">Lokasi diambil: ${escapeHtml(formatLocalTimestamp(obs.location_recorded_at))}</p>
        ${evidenceHtml}
        <a href="/ranger/laporan/buat?offline_observation=${encodeURIComponent(obs.client_uuid)}" class="inline-flex min-h-11 items-center text-sm font-medium text-forest-700 underline">
            Laporkan insiden dari temuan
        </a>
    `;

    list.prepend(article);
}

export function applyPatrolActionBodyForStatus(execution, status) {
    const body = execution?.querySelector('[data-patrol-action-body]');
    if (!body) return;

    const finishUrl = execution.dataset.finishUrl || '#';
    const messageEl = body.querySelector('[data-execution-message]');
    const refreshEl = body.querySelector('[data-state-refresh]');

    Array.from(body.children).forEach((child) => {
        if (child !== messageEl && child !== refreshEl) {
            child.remove();
        }
    });

    if (status === 'Berlangsung') {
        const { unvisited } = recalculateCheckpointCounts();
        const wrap = document.createElement('div');
        wrap.className = 'space-y-3';
        wrap.innerHTML = `
            <button type="button" data-finish-open class="inline-flex items-center justify-center gap-2 rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-100">
                Akhiri patroli
            </button>
        `;
        const dialog = document.createElement('dialog');
        dialog.setAttribute('data-finish-dialog', '');
        dialog.setAttribute('aria-labelledby', 'finish-title');
        dialog.className = 'm-auto w-[calc(100%-2rem)] max-w-md rounded-2xl p-6 shadow-xl backdrop:bg-slate-900/50';
        dialog.innerHTML = `
            <h2 id="finish-title" class="text-lg font-bold text-slate-900">Akhiri patroli ini?</h2>
            <p class="my-2 text-sm text-slate-500">
                Masih ada <strong data-unvisited-count class="text-slate-700">${unvisited} checkpoint</strong> belum dikunjungi. Patroli tetap dapat diakhiri.
            </p>
            <form method="POST" action="${escapeHtml(finishUrl)}" data-patrol-mutation class="mt-4 space-y-2">
                <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">
                    Ya, akhiri patroli
                </button>
                <button type="button" data-finish-cancel class="inline-flex w-full items-center justify-center rounded-lg bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">
                    Batal
                </button>
            </form>
        `;
        body.appendChild(wrap);
        body.appendChild(dialog);
        ensureCheckpointFormsVisible();
        ensureObservationFormVisible();
    } else if (status === 'Selesai') {
        removeCheckpointForms();
        document.querySelector('[data-observation-details]')?.remove();
    }

    const mapContainer = document.getElementById('patrol-map');
    if (mapContainer) {
        mapContainer.dataset.patrolStatus = status;
    }

    execution.dataset.status = status;
    window.dispatchEvent(new CustomEvent('fg:patrol-status-changed', { detail: { status } }));
}

export async function hydratePatrolShowFromOffline() {
    const api = window.ForestGuardOffline;
    if (!api) return;

    const execution = document.querySelector('[data-patrol-execution]');
    if (!execution) return;

    const patrolId = Number(execution.dataset.patrolId || 0);
    if (!patrolId) return;

    try {
        const overlay = await api.getPatrolOfflineOverlay(patrolId);
        const serverStatus = execution.dataset.status || 'Ditugaskan';

        if (overlay.latestPatrolState) {
            const localStatus = overlay.latestPatrolState.status;
            if (localStatus && localStatus !== serverStatus) {
                if (overlay.latestPatrolState.started_at) {
                    execution.dataset.startedAt = overlay.latestPatrolState.started_at;
                }
                updatePatrolStatusBadge(localStatus, overlay.latestPatrolState.sync_status === 'pending');
                applyPatrolActionBodyForStatus(execution, localStatus);
            }
        }

        for (const cp of overlay.checkpoints) {
            const li = document.querySelector(`[data-checkpoints-card] li[data-checkpoint-id="${cp.planned_checkpoint_id}"]`);
            if (li) {
                applyCheckpointVisitUI(li, cp);
            }
        }

        for (const obs of [...overlay.observations].reverse()) {
            prependOfflineObservationUI(obs);
        }

        if (overlay.tracks.length > 0) {
            const tracksCountEl = document.querySelector('[data-patrol-tracks-count]');
            if (tracksCountEl) {
                const pendingCount = overlay.tracks.filter((t) => t.sync_status === 'pending').length;
                if (pendingCount > 0) {
                    tracksCountEl.textContent = `${Number(tracksCountEl.textContent || 0) + pendingCount}`;
                }
            }
            window.dispatchEvent(new CustomEvent('fg:offline-tracks-hydrated', { detail: { tracks: overlay.tracks } }));
        }
    } catch {
        // Ignore hydration errors silently
    }
}

export async function hydratePatrolIndexFromOffline() {
    const api = window.ForestGuardOffline;
    if (!api) return;

    const section = document.querySelector('[data-patrol-assignments]');
    if (!section) return;

    try {
        const localPatrols = await api.getAllFromStore(api.STORES.PATROLS);
        if (!Array.isArray(localPatrols) || localPatrols.length === 0) return;

        const latestByPatrolId = new Map();
        const sorted = [...localPatrols].sort((a, b) => String(a.updated_at || a.created_at).localeCompare(String(b.updated_at || b.created_at)));
        for (const entry of sorted) {
            latestByPatrolId.set(Number(entry.patrol_id), entry);
        }

        latestByPatrolId.forEach((entry, patrolId) => {
            const card = section.querySelector(`[data-patrol-card-id="${patrolId}"]`);
            if (!card) return;
            const badges = card.querySelector('[data-patrol-card-badges]');
            if (!badges) return;

            const isPending = entry.sync_status === 'pending';
            if (entry.status === 'Berlangsung') {
                badges.innerHTML = `
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                        Berlangsung
                    </span>
                    ${isPending ? '<span data-offline-pending-badge class="inline-flex items-center rounded-full border border-amber-300 bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900">Tersimpan di perangkat (tertunda)</span>' : ''}
                `;
            } else if (entry.status === 'Selesai') {
                badges.innerHTML = `
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                        Selesai
                    </span>
                    ${isPending ? '<span data-offline-pending-badge class="inline-flex items-center rounded-full border border-amber-300 bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-900">Tersimpan di perangkat (tertunda)</span>' : ''}
                `;
            }
        });
    } catch {
        // Ignore index hydration errors
    }
}
