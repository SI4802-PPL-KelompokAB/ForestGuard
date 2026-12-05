import { captureDeviceLocation } from './device-location';
import {
    applyCheckpointVisitUI,
    prependOfflineObservationUI,
} from './offline/ranger-patrol-ui';

const fieldRecording = document.querySelector('[data-field-recording]');
const checkpointsCard = document.querySelector('[data-checkpoints-card]');
const execution = document.querySelector('[data-patrol-execution]');

if (fieldRecording && execution) {
    const message = fieldRecording.querySelector('[data-field-message]');
    let busy = false;
    let location = null;

    const getForm = () => fieldRecording.querySelector('[data-observation-form]');
    const getLocationDisplay = () => fieldRecording.querySelector('[data-observation-location]');

    const showLocation = (value) => {
        location = value;
        const form = getForm();
        const locationDisplay = getLocationDisplay();
        if (!form || !value) return;

        const latitudeInput = form.elements.namedItem('latitude');
        const longitudeInput = form.elements.namedItem('longitude');
        const locationRecordedAtInput = form.elements.namedItem('location_recorded_at');

        if (latitudeInput) latitudeInput.value = value.latitude;
        if (longitudeInput) longitudeInput.value = value.longitude;
        if (locationRecordedAtInput) locationRecordedAtInput.value = value.location_recorded_at;

        for (const input of [latitudeInput, longitudeInput]) {
            input?.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (locationDisplay) {
            locationDisplay.textContent = `Lokasi GPS: ${value.latitude.toFixed(7)}, ${value.longitude.toFixed(7)}. Diambil ${new Date(value.location_recorded_at).toLocaleString('id-ID')}.`;
        }
    };

    const updateLocationFromPicker = (event) => {
        const form = getForm();
        const locationDisplay = getLocationDisplay();
        const locationRecordedAtInput = form?.elements.namedItem('location_recorded_at');
        const latitudeValue = String(event.detail.latitude).trim();
        const longitudeValue = String(event.detail.longitude).trim();
        const latitude = Number(latitudeValue);
        const longitude = Number(longitudeValue);

        if (latitudeValue === '' || longitudeValue === '' || !Number.isFinite(latitude) || !Number.isFinite(longitude)
            || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
            location = null;
            if (locationRecordedAtInput) locationRecordedAtInput.value = '';
            if (locationDisplay) locationDisplay.textContent = 'Belum ada lokasi yang valid dipilih.';
            return;
        }

        location = {
            latitude,
            longitude,
            location_recorded_at: new Date().toISOString(),
        };
        if (locationRecordedAtInput) locationRecordedAtInput.value = location.location_recorded_at;
        if (locationDisplay) locationDisplay.textContent = `Lokasi dipilih: ${latitude.toFixed(7)}, ${longitude.toFixed(7)}.`;
    };

    const setBusy = (value) => {
        busy = value;
        document.querySelectorAll('[data-checkpoint-form] button, [data-observation-form] button').forEach((button) => {
            button.disabled = value;
        });
        getForm()?.setAttribute('aria-busy', String(value));
    };

    const showError = (error) => {
        message.textContent = error instanceof TypeError || error.name === 'TimeoutError' || error instanceof SyntaxError
            ? 'Penyimpanan belum dapat dikonfirmasi. Periksa koneksi dan coba lagi; catatan tetap ada.'
            : error.message;
        message.scrollIntoView({ block: 'nearest' });
    };

    const save = async (target, data) => {
        if (!navigator.onLine) throw new Error('Koneksi terputus. Data belum tersimpan; sambungkan internet dan coba lagi.');
        const response = await fetch(target.action, {
            method: 'POST',
            body: data,
            headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(30000),
        });
        if (response.status === 401 || response.status === 419) {
            throw new Error('Sesi atau token keamanan kedaluwarsa. Data Anda belum terkirim; silakan masuk kembali.');
        }
        const result = await response.json();
        if (!response.ok) {
            throw new Error(response.status === 422
                ? Object.values(result.errors || {}).flat().join('\n') || result.message
                : response.status >= 500
                    ? 'Server gagal mengonfirmasi penyimpanan. Coba lagi; catatan tetap ada.'
                    : result.message || 'Penyimpanan ditolak. Muat ulang untuk memeriksa status patroli.');
        }
        return result;
    };

    fieldRecording.addEventListener('location-picker:change', updateLocationFromPicker);

    checkpointsCard?.addEventListener('submit', async (event) => {
        const target = event.target.closest('[data-checkpoint-form]');
        if (!target) return;
        event.preventDefault();
        if (execution.dataset.status !== 'Berlangsung') {
            message.textContent = 'Checkpoint hanya dapat dicatat saat patroli Berlangsung.';
            return;
        }
        if (busy) return;
        setBusy(true);
        message.textContent = 'Mengambil GPS aktual untuk checkpoint…';
        try {
            const point = await captureDeviceLocation();

            if (!navigator.onLine && window.ForestGuardOffline) {
                const li = target.closest('li[data-checkpoint-id]');
                const patrolId = Number(execution.dataset.patrolId || fieldRecording.dataset.patrolId || 0);
                const patrolClientUuid = execution.dataset.patrolUuid || fieldRecording.dataset.patrolUuid || null;
                const plannedCheckpointId = Number(li?.dataset.checkpointId || 0);
                const checkpointId = li?.dataset.checkpointMasterId ? Number(li.dataset.checkpointMasterId) : null;
                const sequence = li?.dataset.checkpointSequence ? Number(li.dataset.checkpointSequence) : null;
                const checkpointName = li?.dataset.checkpointName || '';
                const checkpointCode = li?.dataset.checkpointCode || '';

                const { record, duplicate } = await window.ForestGuardOffline.recordCheckpointOffline({
                    patrolId,
                    patrolClientUuid,
                    plannedCheckpointId,
                    checkpointId,
                    sequence,
                    checkpointName,
                    checkpointCode,
                    latitude: point.latitude,
                    longitude: point.longitude,
                    visitedAt: point.location_recorded_at,
                    serverStatus: execution.dataset.status,
                });

                applyCheckpointVisitUI(li, record);
                window.dispatchEvent(new CustomEvent('patrol-checkpoint-recorded', {
                    detail: {
                        id: plannedCheckpointId,
                        offline: true,
                        latitude: record.latitude,
                        longitude: record.longitude,
                    },
                }));
                window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
                message.textContent = duplicate
                    ? 'Checkpoint sudah tercatat di perangkat.'
                    : 'Kunjungan checkpoint tersimpan di perangkat (tertunda).';
                return;
            }

            const data = new FormData(target);
            data.set('latitude', point.latitude);
            data.set('longitude', point.longitude);
            message.textContent = 'Menyimpan kunjungan checkpoint…';
            const result = await save(target, data);
            checkpointsCard.innerHTML = result.checkpoints_html;
            const remaining = document.querySelector('[data-unvisited-count]');
            if (remaining) remaining.textContent = `${result.unvisited_count} checkpoint`;
            const distance = document.querySelector('[data-patrol-distance]');
            if (distance && result.total_distance_km !== null) distance.textContent = `${result.total_distance_km} km`;
            window.dispatchEvent(new CustomEvent('patrol-checkpoint-recorded', { detail: { id: result.checkpoint.id } }));
            message.textContent = result.message;
        } catch (error) {
            showError(error);
        } finally {
            setBusy(false);
        }
    });

    fieldRecording.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-observation-form]');
        if (!form) return;
        event.preventDefault();
        if (execution.dataset.status !== 'Berlangsung') {
            message.textContent = 'Observasi hanya dapat ditambahkan saat patroli Berlangsung.';
            return;
        }
        if (busy) return;
        setBusy(true);
        try {
            const latitudeInput = form.elements.namedItem('latitude');
            const longitudeInput = form.elements.namedItem('longitude');
            if (!location) {
                if ((latitudeInput?.value.trim() || '') !== '' || (longitudeInput?.value.trim() || '') !== '') {
                    throw new Error('Lokasi kejadian belum ditentukan. Ambil lokasi GPS atau pilih titik pada peta.');
                }
                message.textContent = 'Mengambil lokasi GPS…';
                showLocation(await captureDeviceLocation());
            }

            if (!navigator.onLine && window.ForestGuardOffline) {
                const patrolId = Number(execution.dataset.patrolId || fieldRecording.dataset.patrolId || 0);
                const patrolClientUuid = execution.dataset.patrolUuid || fieldRecording.dataset.patrolUuid || null;
                const forestAreaId = fieldRecording.dataset.forestAreaId ? Number(fieldRecording.dataset.forestAreaId) : null;
                const category = form.elements.namedItem('category')?.value || '';
                const description = form.elements.namedItem('description')?.value || '';
                const photoInput = form.querySelector('input[type="file"][name="photo"]');
                const selectedFile = photoInput?.files?.[0] || null;
                const compressedPhoto = selectedFile
                    ? await window.ForestGuardOffline.validateAndCompressPhoto(selectedFile)
                    : null;

                const { record, evidenceRecord } = await window.ForestGuardOffline.recordObservationOffline({
                    patrolId,
                    patrolClientUuid,
                    forestAreaId,
                    category,
                    description,
                    latitude: location.latitude,
                    longitude: location.longitude,
                    locationRecordedAt: location.location_recorded_at,
                    photo: compressedPhoto,
                    serverStatus: execution.dataset.status,
                });

                prependOfflineObservationUI({
                    ...record,
                    evidence: evidenceRecord,
                });
                form.reset();
                const uuidField = form.elements.namedItem('client_uuid');
                if (uuidField) uuidField.value = window.ForestGuardOffline.generateUuid();
                showLocation(location);
                window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
                message.textContent = 'Observasi lapangan tersimpan di perangkat (tertunda).';
                return;
            }

            message.textContent = 'Menyimpan observasi…';
            const result = await save(form, new FormData(form));
            fieldRecording.querySelector('[data-observations-list]').innerHTML = result.observations_html;
            form.reset();
            form.elements.namedItem('client_uuid').value = result.next_client_uuid;
            showLocation(location);
            message.textContent = result.message;
        } catch (error) {
            showError(error);
        } finally {
            setBusy(false);
        }
    });
}
