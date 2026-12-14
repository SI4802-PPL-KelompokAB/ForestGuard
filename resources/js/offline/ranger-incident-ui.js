function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getDateTimeParts(date, timeZone, includeSeconds = false) {
    const options = {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    };
    if (includeSeconds) {
        options.second = '2-digit';
    }

    return Object.fromEntries(
        new Intl.DateTimeFormat('en-US', options)
            .formatToParts(date)
            .filter((part) => part.type !== 'literal')
            .map((part) => [part.type, part.value]),
    );
}

function formatLocalDateTimeInput(isoString, timeZone) {
    const date = isoString ? new Date(isoString) : new Date();
    const parts = getDateTimeParts(date, timeZone);
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

function localDateTimeToIso(value, timeZone) {
    const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(value);
    if (!match) {
        return null;
    }

    const [year, month, day, hour, minute] = match.slice(1, 6).map(Number);
    const second = Number(match[6] || 0);
    const localTimestamp = Date.UTC(year, month - 1, day, hour, minute, second);
    let timestamp = localTimestamp;

    for (let attempt = 0; attempt < 3; attempt += 1) {
        const parts = getDateTimeParts(new Date(timestamp), timeZone, true);
        const representedTimestamp = Date.UTC(
            Number(parts.year),
            Number(parts.month) - 1,
            Number(parts.day),
            Number(parts.hour),
            Number(parts.minute),
            Number(parts.second),
        );
        const adjustment = localTimestamp - representedTimestamp;
        if (adjustment === 0) {
            return new Date(timestamp).toISOString();
        }
        timestamp += adjustment;
    }

    throw new Error('Waktu kejadian tidak valid pada zona waktu aplikasi.');
}

function showIncidentBanner(container, type, title, items) {
    if (!container) return;
    const isError = type === 'error';
    container.className = isError
        ? 'rounded-lg bg-red-50 p-4 border border-red-200'
        : 'rounded-lg bg-amber-50 p-4 border border-amber-200';
    container.hidden = false;
    container.innerHTML = `
        <h2 class="text-sm font-semibold ${isError ? 'text-red-800' : 'text-amber-900'}">${escapeHtml(title)}</h2>
        <ul class="mt-2 list-disc list-inside text-xs ${isError ? 'text-red-700' : 'text-amber-800'} space-y-1">
            ${items.map((item) => `<li>${escapeHtml(item)}</li>`).join('')}
        </ul>
    `;
    container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

async function renderOfflineIncidentsList(api) {
    const listContainer = document.querySelector('[data-offline-incidents-list]');
    if (!listContainer) return;

    try {
        const incidents = await api.getAllFromStore(api.STORES.INCIDENTS);
        const queueItems = await api.getSyncQueue();
        const syncedQueueByUuid = new Map(
            queueItems
                .filter((item) => item.entity_type === 'incident' && item.status === 'synced')
                .map((item) => [item.client_uuid, item]),
        );
        const syncedServerByUuid = new Map();

        if (navigator.onLine) {
            const response = await fetch('/sync', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });

            if (response.ok) {
                const body = await response.json();
                (body.data || [])
                    .filter((item) => item.entity_type === 'incident' && item.status === 'synced')
                    .forEach((item) => syncedServerByUuid.set(item.client_uuid, item));
            }
        }

        await Promise.all(incidents
            .filter((item) => item.sync_status !== 'synced' && (syncedQueueByUuid.has(item.client_uuid) || syncedServerByUuid.has(item.client_uuid)))
            .map((item) => {
                const queueItem = syncedQueueByUuid.get(item.client_uuid) || syncedServerByUuid.get(item.client_uuid);
                const updates = {
                    status: 'synced',
                    entity_id: queueItem.entity_id || null,
                    attempts: queueItem.attempts,
                    synced_at: queueItem.synced_at || new Date().toISOString(),
                    error_message: null,
                };

                return Promise.all([
                    api.updateSyncQueueItem(item.client_uuid, updates),
                    api.updateLocalEntityStatus(api.STORES.INCIDENTS, item.client_uuid, {
                    sync_status: 'synced',
                    server_id: queueItem.entity_id || null,
                    synced_at: updates.synced_at,
                    error_message: null,
                    }),
                ]);
            }));

        const pendingIncidents = incidents
            .filter((item) => {
                const queueItem = syncedQueueByUuid.get(item.client_uuid);
                return (item.sync_status === 'pending' || item.sync_status === 'failed')
                    && !queueItem
                    && !syncedServerByUuid.has(item.client_uuid);
            })
            .sort((a, b) => String(b.reported_at || '').localeCompare(String(a.reported_at || '')));

        const wrapper = document.querySelector('[data-offline-incidents-section]');
        if (wrapper) {
            wrapper.hidden = pendingIncidents.length === 0;
        }

        if (pendingIncidents.length === 0) {
            listContainer.innerHTML = '';
            return;
        }

        listContainer.innerHTML = pendingIncidents.map((inc) => `
            <div data-offline-incident-uuid="${escapeHtml(inc.client_uuid)}" class="rounded-xl border border-amber-200 bg-amber-50/50 p-4 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold text-slate-900">${escapeHtml(inc.incident_type_name || 'Insiden')} · ${escapeHtml(inc.forest_area_name || 'Kawasan Hutan')}</p>
                    <span data-offline-pending-badge class="inline-flex items-center rounded-full border border-amber-300 bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
                        Tersimpan di perangkat (tertunda)
                    </span>
                </div>
                <p class="mt-1.5 text-slate-700">${escapeHtml(inc.description)}</p>
                <p class="mt-1 text-xs text-slate-500">
                    UUID: <span class="font-mono">${escapeHtml(inc.client_uuid)}</span> · GPS: ${escapeHtml(inc.latitude)}, ${escapeHtml(inc.longitude)}
                </p>
                <p class="text-xs text-slate-500">
                    Waktu kejadian: ${escapeHtml(new Date(inc.occurred_at).toLocaleString('id-ID'))} · Dilaporkan lokal: ${escapeHtml(new Date(inc.reported_at).toLocaleString('id-ID'))}
                </p>
            </div>
        `).join('');
    } catch {
        // Ignore list render error
    }
}

export async function initRangerIncidentOfflineSupport() {
    const api = window.ForestGuardOffline;
    if (!api) return;

    window.addEventListener('fg:offline-queue-updated', () => {
        renderOfflineIncidentsList(api);
    });

    const incidentListRender = renderOfflineIncidentsList(api);
    const form = document.getElementById('incidentForm');
    if (!form || !form.dataset.offlineIncident) {
        await incidentListRender;
        return;
    }

    const messageBox = document.querySelector('[data-offline-incident-feedback]');
    const params = new URLSearchParams(window.location.search);
    const offlineObsUuid = params.get('offline_observation');
    const timeZone = form.dataset.timezone || 'UTC';

    // Hydrate offline active patrol or offline source observation if page was cached before patrol started
    const formHydration = (async () => {
        try {
            if (offlineObsUuid) {
                const obs = await api.getOfflineObservationByUuid(offlineObsUuid);
                if (obs) {
                    const descEl = document.getElementById('description');
                    if (descEl && !descEl.value) {
                        descEl.value = obs.description || '';
                        descEl.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    const latEl = form.querySelector('input[name="latitude"]');
                    const lngEl = form.querySelector('input[name="longitude"]');
                    if (latEl && lngEl) {
                        latEl.value = String(obs.latitude);
                        lngEl.value = String(obs.longitude);
                        latEl.dispatchEvent(new Event('input', { bubbles: true }));
                        lngEl.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    if (obs.forest_area_id) {
                        const areaSelect = document.getElementById('forest_area_id');
                        if (areaSelect) areaSelect.value = String(obs.forest_area_id);
                    }
                    if (obs.patrol_id) {
                        let patrolInput = form.querySelector('input[name="patrol_id"]');
                        if (!patrolInput) {
                            patrolInput = document.createElement('input');
                            patrolInput.type = 'hidden';
                            patrolInput.name = 'patrol_id';
                            form.appendChild(patrolInput);
                        }
                        patrolInput.value = String(obs.patrol_id);
                    }
                    let obsUuidInput = form.querySelector('input[name="source_observation_uuid"]');
                    if (!obsUuidInput) {
                        obsUuidInput = document.createElement('input');
                        obsUuidInput.type = 'hidden';
                        obsUuidInput.name = 'source_observation_uuid';
                        form.appendChild(obsUuidInput);
                    }
                    obsUuidInput.value = obs.client_uuid;

                    const occurredInput = document.getElementById('occurred_at');
                    if (occurredInput && obs.observed_at) {
                        occurredInput.value = formatLocalDateTimeInput(obs.observed_at, timeZone);
                    }

                    const sourceBanner = document.querySelector('[data-offline-source-observation]');
                    if (sourceBanner) {
                        sourceBanner.hidden = false;
                        sourceBanner.textContent = `Dari observasi offline (${obs.category}). Lengkapi jenis insiden dan foto bukti sebelum menyimpan.`;
                    }
                }
            } else if (!form.querySelector('input[name="patrol_id"]')) {
                const activePatrol = await api.hasActiveInProgressPatrol();
                if (activePatrol) {
                    const patrolInput = document.createElement('input');
                    patrolInput.type = 'hidden';
                    patrolInput.name = 'patrol_id';
                    patrolInput.value = String(activePatrol.id);
                    form.appendChild(patrolInput);
                }
            }
        } catch {
            // Ignore hydration fallback errors
        }
    })();

    form.addEventListener('submit', async (event) => {
        if (navigator.onLine) {
            return;
        }

        event.preventDefault();

        const btnSubmit = document.getElementById('btnSubmit');
        const originalLabel = btnSubmit?.innerHTML || 'Kirim Laporan';
        if (btnSubmit) {
            btnSubmit.disabled = true;
            btnSubmit.textContent = 'Menyimpan Offline...';
        }

        try {
            await formHydration;

            const selectedType = form.querySelector('input[name="incident_type_id"]:checked');
            const typeName = selectedType?.closest('label')?.querySelector('span')?.textContent?.trim() || '';
            const areaSelect = document.getElementById('forest_area_id');
            const areaName = areaSelect?.selectedOptions?.[0]?.textContent?.trim() || '';
            const occurredAt = localDateTimeToIso(document.getElementById('occurred_at')?.value || '', timeZone);
            const description = document.getElementById('description')?.value || '';
            const latitude = form.querySelector('input[name="latitude"]')?.value || '';
            const longitude = form.querySelector('input[name="longitude"]')?.value || '';
            const gpsAccuracy = form.querySelector('input[name="gps_accuracy"]')?.value || null;
            const patrolId = form.querySelector('input[name="patrol_id"]')?.value || null;
            const sourceObsUuid = form.querySelector('input[name="source_observation_uuid"]')?.value || null;
            const sourceObsId = form.querySelector('input[name="source_observation_id"]')?.value || null;
            const clientUuid = document.getElementById('client_uuid')?.value || api.generateUuid();
            const photoFile = document.getElementById('photo')?.files?.[0] || null;

            const compressedPhoto = await api.validateAndCompressPhoto(photoFile);

            const { record } = await api.createIncidentOffline({
                clientUuid,
                incidentTypeId: selectedType ? Number(selectedType.value) : null,
                incidentTypeName: typeName,
                forestAreaId: areaSelect?.value ? Number(areaSelect.value) : null,
                forestAreaName: areaName,
                patrolId: patrolId ? Number(patrolId) : null,
                sourceObservationId: sourceObsId ? Number(sourceObsId) : null,
                sourceObservationUuid: sourceObsUuid,
                occurredAt,
                description,
                latitude,
                longitude,
                gpsAccuracy,
                photo: compressedPhoto,
            });

            showIncidentBanner(messageBox, 'offline', 'Tersimpan di perangkat (tertunda)', [
                `Laporan insiden (${record.client_uuid}) berhasil disimpan ke penyimpanan lokal offline.`,
                'Admin baru dapat melihat laporan ini setelah perangkat online dan disinkronkan.',
            ]);

            form.reset();
            const uuidInput = document.getElementById('client_uuid');
            if (uuidInput) uuidInput.value = api.generateUuid();
            const occurredInput = document.getElementById('occurred_at');
            if (occurredInput) occurredInput.value = formatLocalDateTimeInput(null, timeZone);
            const preview = document.getElementById('photoPreview');
            if (preview) preview.classList.add('hidden');
            const descInput = document.getElementById('description');
            descInput?.dispatchEvent(new Event('input', { bubbles: true }));

            window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
            await renderOfflineIncidentsList(api);
        } catch (error) {
            showIncidentBanner(messageBox, 'error', 'Gagal menyimpan laporan offline:', [
                error?.message || 'Periksa kelengkapan formulir laporan.',
            ]);
        } finally {
            if (btnSubmit) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = originalLabel;
            }
        }
    });

    await Promise.all([incidentListRender, formHydration]);
}
