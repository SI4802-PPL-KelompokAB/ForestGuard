import { rememberDevicePosition } from './device-location';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

window.L = L;

/**
 * PBI-07 & PBI-18: Pelacakan Rute GPS Selama Patroli (FR-07, FR-12)
 * Merekam titik koordinat GPS perangkat Ranger secara berkala saat patroli berlangsung,
 * memvisualisasikan rute di peta Leaflet, dan menyimpannya ke IndexedDB saat offline.
 */

const patrolExecution = document.querySelector('[data-patrol-execution]');
const mapContainer = document.getElementById('patrol-map');
const distanceDisplay = document.querySelector('[data-patrol-distance]');
const gpsIndicator = document.querySelector('[data-gps-indicator]');
const tracksCountDisplay = document.querySelector('[data-patrol-tracks-count]');

if (mapContainer) {
    initPatrolTrackingAndMap();
}

async function initPatrolTrackingAndMap() {
    const isRanger = Boolean(patrolExecution);
    const patrolId = patrolExecution?.dataset.patrolId ? Number(patrolExecution.dataset.patrolId) : null;
    const patrolClientUuid = patrolExecution?.dataset.patrolUuid || null;
    let patrolStatus = mapContainer.dataset.patrolStatus || patrolExecution?.dataset.status || '';
    const isCompleted = () => patrolStatus === 'Selesai';
    const isRunning = () => patrolStatus === 'Berlangsung';
    const tracksUrl = mapContainer.dataset.patrolTracksUrl;
    const recordTrackUrl = mapContainer.dataset.recordTrackUrl;
    const forestCenterLat = Number(mapContainer.dataset.forestCenterLat);
    const forestCenterLng = Number(mapContainer.dataset.forestCenterLng);
    const initialCenter = !isNaN(forestCenterLat) && !isNaN(forestCenterLng) && forestCenterLat !== 0 && forestCenterLng !== 0
        ? [forestCenterLat, forestCenterLng]
        : [-6.917464, 107.619123];
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value;

    await ensureLeafletLoaded();

    if (!window.L) {
        console.warn('Leaflet could not be loaded.');
        return;
    }

    mapContainer.style.height = '450px';
    mapContainer.style.minHeight = '450px';
    mapContainer.style.width = '100%';
    mapContainer.style.display = 'block';

    const map = L.map(mapContainer).setView(initialCenter, 14);

    setTimeout(() => {
        map.invalidateSize();
    }, 50);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OpenStreetMap contributors',
    }).addTo(map);

    const polyline = L.polyline([], {
        color: '#15803d',
        weight: 4,
        opacity: 0.85,
        smoothFactor: 1,
    }).addTo(map);

    let currentMarker = null;
    const allBounds = [];

    window.addEventListener('patrol-checkpoint-recorded', async (event) => {
        const detail = event?.detail || {};
        if (detail.offline && Number.isFinite(Number(detail.latitude)) && Number.isFinite(Number(detail.longitude))) {
            polyline.addLatLng([Number(detail.latitude), Number(detail.longitude)]);
            if (tracksCountDisplay) {
                tracksCountDisplay.textContent = String(Number(tracksCountDisplay.textContent || 0) + 1);
            }
            return;
        }

        try {
            const response = await fetch(tracksUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const result = await response.json();
            polyline.setLatLngs(result.tracks.map((track) => [Number(track.latitude), Number(track.longitude)]));
        } catch (error) {
            console.warn('Rute belum dapat dimuat ulang:', error);
        }
    });

    window.addEventListener('fg:offline-tracks-hydrated', (event) => {
        const offlineTracks = event?.detail?.tracks || [];
        offlineTracks.forEach((t) => {
            if (Number.isFinite(Number(t.latitude)) && Number.isFinite(Number(t.longitude))) {
                polyline.addLatLng([Number(t.latitude), Number(t.longitude)]);
            }
        });
    });

    if (mapContainer.dataset.checkpoints) {
        try {
            const checkpoints = JSON.parse(mapContainer.dataset.checkpoints);
            if (Array.isArray(checkpoints)) {
                checkpoints.forEach((cp) => {
                    const lat = Number(cp.lat);
                    const lng = Number(cp.lng);
                    if (!isNaN(lat) && !isNaN(lng)) {
                        allBounds.push([lat, lng]);
                        const isVisited = Boolean(cp.visited);

                        const markerHtml = `
                            <div class="flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold text-white shadow-md border-2 border-white ${isVisited ? 'bg-emerald-600' : 'bg-amber-500'}">
                                ${cp.sequence || '•'}
                            </div>
                        `;

                        const customIcon = L.divIcon({
                            html: markerHtml,
                            className: 'custom-cp-marker',
                            iconSize: [28, 28],
                            iconAnchor: [14, 14],
                            popupAnchor: [0, -14],
                        });

                        L.marker([lat, lng], { icon: customIcon })
                            .addTo(map)
                            .bindPopup(`
                                <div class="p-1 text-xs">
                                    <strong class="text-sm font-semibold text-slate-800">${cp.name}</strong>
                                    <span class="text-slate-400">(${cp.code})</span><br>
                                    <span class="text-slate-500">Urutan Checkpoint #${cp.sequence}</span><br>
                                    <span class="inline-block mt-1.5 px-2 py-0.5 rounded text-[11px] font-medium ${isVisited ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">
                                        ${isVisited ? '✓ Sudah Dikunjungi' : 'Belum Dikunjungi'}
                                    </span>
                                </div>
                            `);
                    }
                });
            }
        } catch (e) {
            console.warn('Gagal memuat checkpoint pada peta:', e);
        }
    }

    if (mapContainer.dataset.forestBoundary) {
        try {
            const boundary = JSON.parse(mapContainer.dataset.forestBoundary);
            if (boundary && boundary.type === 'Polygon' && Array.isArray(boundary.coordinates?.[0])) {
                const polygonCoords = boundary.coordinates[0].map((coord) => [Number(coord[1]), Number(coord[0])]);
                L.polygon(polygonCoords, {
                    color: '#059669',
                    weight: 2,
                    fillColor: '#10b981',
                    fillOpacity: 0.15,
                    dashArray: '5, 5',
                }).addTo(map).bindPopup(`Kawasan Hutan: ${mapContainer.dataset.forestAreaName || 'Area Konservasi'}`);

                polygonCoords.forEach((c) => allBounds.push(c));
            }
        } catch (e) {
            console.warn('Gagal memuat batas kawasan hutan:', e);
        }
    }

    const liveIcon = L.divIcon({
        html: `
            <div style="position:relative;display:flex;align-items:center;justify-content:center;width:32px;height:32px;">
                <span style="position:absolute;width:100%;height:100%;border-radius:50%;background:#10b981;opacity:0.75;animation:ping 1.5s cubic-bezier(0,0,0.2,1) infinite;"></span>
                <div style="position:relative;width:24px;height:24px;border-radius:50%;background:#047857;border:2.5px solid #ffffff;box-shadow:0 4px 6px -1px rgba(0,0,0,0.3);display:flex;align-items:center;justify-content:center;color:#ffffff;">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:12px;height:12px;" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="12" r="4" fill="currentColor"/></svg>
                </div>
            </div>
        `,
        className: 'custom-live-marker',
        iconSize: [32, 32],
        iconAnchor: [16, 16],
        popupAnchor: [0, -16],
    });

    if (tracksUrl && navigator.onLine) {
        try {
            const response = await fetch(tracksUrl, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (response.ok) {
                const data = await response.json();
                if (Array.isArray(data.tracks) && data.tracks.length > 0) {
                    const latLngs = data.tracks.map((t) => [Number(t.latitude), Number(t.longitude)]);
                    polyline.setLatLngs(latLngs);
                    latLngs.forEach((coord) => allBounds.push(coord));

                    L.circleMarker(latLngs[0], {
                        radius: 7,
                        color: '#047857',
                        fillColor: '#10b981',
                        fillOpacity: 1,
                    }).addTo(map).bindPopup('Titik Awal');

                    const latest = latLngs[latLngs.length - 1];
                    if (isRunning()) {
                        currentMarker = L.marker(latest, { icon: liveIcon }).addTo(map).bindPopup('Posisi Terkini Ranger');
                    } else if (latLngs.length > 1 || isCompleted()) {
                        currentMarker = L.circleMarker(latest, {
                            radius: 7,
                            color: '#1e293b',
                            fillColor: isCompleted() ? '#0f172a' : '#475569',
                            fillOpacity: 1,
                        }).addTo(map).bindPopup(isCompleted() ? 'Titik Akhir Patroli' : 'Titik Terakhir');
                    }
                }
            }
        } catch (e) {
            console.warn('Gagal memuat track sebelumnya:', e);
        }
    }

    if (allBounds.length > 0) {
        map.fitBounds(L.latLngBounds(allBounds), { padding: [40, 40] });
    }

    setTimeout(() => {
        map.invalidateSize();
    }, 250);

    let watcherStarted = false;
    let watchId = null;

    const startGpsWatcher = () => {
        if (watcherStarted || !isRunning() || !recordTrackUrl || !navigator.geolocation) {
            return;
        }
        watcherStarted = true;

        let lastObservedLat = null;
        let lastObservedLon = null;
        let pendingQueue = JSON.parse(localStorage.getItem('pending_patrol_tracks_' + recordTrackUrl) || '[]');

        const updateGpsStatus = (text, isSuccess) => {
            if (gpsIndicator) {
                gpsIndicator.innerHTML = `
                    <span class="inline-block h-2 w-2 rounded-full ${isSuccess ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500'}"></span>
                    <span>${text}</span>
                `;
            }
        };

        const flushPendingQueue = async () => {
            if (pendingQueue.length === 0 || !navigator.onLine) return;
            try {
                const flushedUuids = pendingQueue.map((item) => item.client_uuid);
                const response = await fetch(recordTrackUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ tracks: pendingQueue }),
                });
                if (response.ok) {
                    pendingQueue = [];
                    localStorage.removeItem('pending_patrol_tracks_' + recordTrackUrl);
                    if (window.ForestGuardOffline) {
                        await window.ForestGuardOffline.markTracksSynced(flushedUuids).catch(() => null);
                        window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
                    }
                }
            } catch {
                // Keep queue for next attempt
            }
        };

        window.addEventListener('online', flushPendingQueue);
        flushPendingQueue();

        const bufferTrackOffline = async (trackItem) => {
            if (isRanger && patrolId && window.ForestGuardOffline) {
                try {
                    await window.ForestGuardOffline.bufferTrackPointOffline({
                        patrolId,
                        patrolClientUuid,
                        clientUuid: trackItem.client_uuid,
                        latitude: trackItem.latitude,
                        longitude: trackItem.longitude,
                        recordedAt: trackItem.recorded_at,
                    });
                    if (tracksCountDisplay) {
                        tracksCountDisplay.textContent = String(Number(tracksCountDisplay.textContent || 0) + 1);
                    }
                    window.dispatchEvent(new CustomEvent('fg:offline-queue-updated'));
                    return;
                } catch {
                    // Fallback to localStorage below
                }
            }

            pendingQueue.push(trackItem);
            localStorage.setItem('pending_patrol_tracks_' + recordTrackUrl, JSON.stringify(pendingQueue));
        };

        const sendTrackPoint = async (lat, lon, recordedAt) => {
            const trackItem = {
                client_uuid: crypto.randomUUID ? crypto.randomUUID() : 'track-' + Date.now() + '-' + Math.random().toString(36).substring(2, 9),
                latitude: Number(lat.toFixed(7)),
                longitude: Number(lon.toFixed(7)),
                recorded_at: recordedAt || new Date().toISOString(),
            };

            polyline.addLatLng([trackItem.latitude, trackItem.longitude]);
            if (!currentMarker) {
                currentMarker = L.marker([trackItem.latitude, trackItem.longitude]).addTo(map).bindPopup('Posisi Terkini');
            } else {
                currentMarker.setLatLng([trackItem.latitude, trackItem.longitude]);
            }
            map.panTo([trackItem.latitude, trackItem.longitude]);

            if (!navigator.onLine) {
                await bufferTrackOffline(trackItem);
                updateGpsStatus('GPS disimpan lokal (Offline)', false);
                return;
            }

            try {
                const response = await fetch(recordTrackUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(trackItem),
                });

                if (response.ok) {
                    const result = await response.json();
                    if (result.total_distance_km !== null && distanceDisplay) {
                        distanceDisplay.textContent = `${result.total_distance_km} km`;
                    }
                    if (result.tracks_count !== undefined && tracksCountDisplay) {
                        tracksCountDisplay.textContent = String(result.tracks_count);
                    }
                    updateGpsStatus('GPS Aktif & Terhubung', true);
                    flushPendingQueue();
                } else {
                    await bufferTrackOffline(trackItem);
                    updateGpsStatus('GPS disimpan antrean lokal', false);
                }
            } catch {
                await bufferTrackOffline(trackItem);
                updateGpsStatus('GPS disimpan antrean lokal', false);
            }
        };

        const showCurrentLocation = (latitude, longitude) => {
            const point = [Number(latitude.toFixed(7)), Number(longitude.toFixed(7))];
            if (!currentMarker) {
                currentMarker = L.marker(point, { icon: liveIcon }).addTo(map).bindPopup('Posisi Terkini');
            } else {
                currentMarker.setLatLng(point);
            }
            map.panTo(point);
        };

        updateGpsStatus('Mencari sinyal GPS...', false);
        watchId = navigator.geolocation.watchPosition(
            (position) => {
                rememberDevicePosition(position);
                const { latitude, longitude, accuracy } = position.coords;

                if (lastObservedLat === null || lastObservedLon === null) {
                    lastObservedLat = latitude;
                    lastObservedLon = longitude;
                    showCurrentLocation(latitude, longitude);
                    updateGpsStatus('GPS aktif; menunggu perpindahan untuk merekam rute', true);
                } else if (Math.abs(latitude - lastObservedLat) > 0.00005 || Math.abs(longitude - lastObservedLon) > 0.00005) {
                    lastObservedLat = latitude;
                    lastObservedLon = longitude;
                    sendTrackPoint(latitude, longitude);
                } else {
                    updateGpsStatus(`GPS Aktif (Akurasi: ±${Math.round(accuracy)}m)`, true);
                }
            },
            (error) => {
                let msg = error.message;
                if (error.code === 1) {
                    msg = 'Akses lokasi/GPS ditolak di browser.';
                } else if (error.code === 2) {
                    msg = 'Sinyal GPS tidak tersedia pada perangkat.';
                } else if (error.code === 3) {
                    msg = 'Pencarian sinyal GPS timeout.';
                }
                console.warn('Geolocation error:', msg);
                updateGpsStatus(`GPS bermasalah: ${msg}`, false);
            },
            {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge: 5000,
            },
        );

        window.addEventListener('beforeunload', () => {
            if (watchId !== null) {
                navigator.geolocation.clearWatch(watchId);
            }
        });
    };

    if (isRunning()) {
        startGpsWatcher();
    }

    window.addEventListener('fg:patrol-status-changed', (event) => {
        patrolStatus = event?.detail?.status || patrolStatus;
        if (isRunning()) {
            startGpsWatcher();
        } else if (watchId !== null) {
            navigator.geolocation.clearWatch(watchId);
            watchId = null;
            watcherStarted = false;
        }
    });
}

function ensureLeafletLoaded() {
    if (window.L) return Promise.resolve();

    return new Promise((resolve) => {
        if (!document.querySelector('link[href*="leaflet"]')) {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(link);
        }

        const script = document.createElement('script');
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.onload = () => resolve();
        script.onerror = () => {
            console.error('Failed to load Leaflet from CDN.');
            resolve();
        };
        document.head.appendChild(script);
    });
}
