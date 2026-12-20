import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

import { incidentPalette } from './incident-palette';

function resolveRiskStyle(totalScore, incidentCount) {
    if (totalScore >= 6 || incidentCount >= 3) {
        return { label: 'Tinggi / Kritis', color: '#b91c1c', fillColor: '#dc2626', fillOpacity: 0.45, weight: 2.5 };
    }
    if (totalScore >= 3 || incidentCount >= 2) {
        return { label: 'Sedang', color: '#c2410c', fillColor: '#f97316', fillOpacity: 0.36, weight: 2 };
    }

    return { label: 'Rendah', color: '#a16207', fillColor: '#facc15', fillOpacity: 0.28, weight: 1.75 };
}

const RiskHeatmapLayer = L.LayerGroup.extend({
    initialize() {
        L.LayerGroup.prototype.initialize.call(this);
        this._points = [];
        this._marker = null;
    },

    setPoints(points, forestAreas = [], incidents = []) {
        this._points = Array.isArray(points) ? points : [];
        this.clearLayers();

        const areaById = new Map();
        const areaByName = new Map();
        (forestAreas || []).forEach((area) => {
            if (area.id != null) areaById.set(String(area.id), area);
            if (area.name) areaByName.set(String(area.name), area);
        });

        // Group filtered incidents by their forest area so the heatmap highlights the area itself
        const statsByAreaKey = new Map();
        const unmatchedIncidents = [];

        (incidents || []).forEach((incident) => {
            const area = (incident.forest_area_id != null && areaById.get(String(incident.forest_area_id)))
                || (incident.forest_area_name && areaByName.get(String(incident.forest_area_name)))
                || null;

            const weight = Math.max(1, Number(incident.risk_weight ?? 1));

            if (area) {
                const key = String(area.id ?? area.name);
                const current = statsByAreaKey.get(key) || { area, count: 0, totalScore: 0 };
                current.count += 1;
                current.totalScore += weight;
                statsByAreaKey.set(key, current);
            } else if (Number.isFinite(Number(incident.lat)) && Number.isFinite(Number(incident.lng))) {
                unmatchedIncidents.push({ incident, weight });
            }
        });

        statsByAreaKey.forEach(({ area, count, totalScore }) => {
            const style = resolveRiskStyle(totalScore, count);
            const popupHtml = `
                <div class="text-xs space-y-1 min-w-[170px]">
                    <div class="font-bold text-slate-900">${escapeHtml(area.name)}</div>
                    <div class="text-slate-600">Tingkat Risiko: <strong style="color:${style.color}">${escapeHtml(style.label)}</strong></div>
                    <div class="text-slate-600">Jumlah Insiden: <strong>${count}</strong></div>
                    <div class="text-slate-600">Skor Risiko Area: <strong>${totalScore}</strong></div>
                </div>
            `;

            if (area.boundary && area.boundary.type === 'Polygon' && Array.isArray(area.boundary.coordinates?.[0])) {
                const latLngs = area.boundary.coordinates[0].map((coord) => [Number(coord[1]), Number(coord[0])]);
                L.polygon(latLngs, {
                    color: style.color,
                    weight: style.weight,
                    fillColor: style.fillColor,
                    fillOpacity: style.fillOpacity,
                    opacity: 0.9,
                    className: 'gis-heatmap-area-zone',
                }).bindPopup(popupHtml).addTo(this);
            } else if (Number.isFinite(Number(area.center_lat)) && Number.isFinite(Number(area.center_lng))) {
                L.circle([Number(area.center_lat), Number(area.center_lng)], {
                    radius: Math.min(9000, 4500 + count * 1200),
                    color: style.color,
                    weight: style.weight,
                    fillColor: style.fillColor,
                    fillOpacity: style.fillOpacity,
                    opacity: 0.85,
                    className: 'gis-heatmap-area-zone',
                }).bindPopup(popupHtml).addTo(this);
            }
        });

        // Fallback geographic circle (in meters, locked to lat/lng) for any incident outside known forest areas
        unmatchedIncidents.forEach(({ incident, weight }) => {
            const style = resolveRiskStyle(weight, 1);
            L.circle([Number(incident.lat), Number(incident.lng)], {
                radius: 2800,
                color: style.color,
                weight: 1.5,
                fillColor: style.fillColor,
                fillOpacity: style.fillOpacity,
                opacity: 0.8,
                className: 'gis-heatmap-area-zone',
            }).addTo(this);
        });

        if (this._marker) {
            this._marker.dataset.pointsCount = String(this._points.length);
        }
    },

    onAdd(map) {
        L.LayerGroup.prototype.onAdd.call(this, map);
        if (!this._marker) {
            this._marker = L.DomUtil.create('div', 'leaflet-heatmap-layer');
            this._marker.setAttribute('data-heatmap-canvas', 'true');
            this._marker.style.position = 'absolute';
            this._marker.style.top = '0';
            this._marker.style.left = '0';
            this._marker.style.width = '1px';
            this._marker.style.height = '1px';
            this._marker.style.opacity = '0.01';
            this._marker.style.pointerEvents = 'none';
        }
        this._marker.dataset.pointsCount = String(this._points.length);
        map.getPanes().overlayPane.appendChild(this._marker);
    },

    onRemove(map) {
        if (this._marker && this._marker.parentNode) {
            this._marker.parentNode.removeChild(this._marker);
        }
        L.LayerGroup.prototype.onRemove.call(this, map);
    },
});

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    }[character]));
}

function initGisMapWorkspace(root) {
    const mapElement = root.querySelector('#gis-map');
    const dataScript = root.querySelector('#gis-initial-data');
    if (!mapElement || !dataScript) {
        return;
    }

    const dataUrl = root.dataset.gisDataUrl;
    const initialData = JSON.parse(dataScript.textContent || '{}');

    mapElement.style.height = '540px';
    mapElement.style.minHeight = '460px';
    mapElement.style.width = '100%';
    mapElement.style.display = 'block';

    // Focus view on West Java bounds (TR-17)
    const westJavaBounds = L.latLngBounds([-7.85, 106.35], [-5.9, 108.85]);
    const map = L.map(mapElement, {
        minZoom: 7,
        maxZoom: 18,
    }).setView([-6.917464, 107.619123], 9);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    const areasLayer = L.layerGroup().addTo(map);
    const routesLayer = L.layerGroup();
    const checkpointsLayer = L.layerGroup();
    const incidentsLayer = L.layerGroup();
    const clustersLayer = L.layerGroup();
    const clusterDrawer = root.querySelector('[data-gis-cluster-drawer]');
    const clusterFilter = root.querySelector('[data-gis-filter="cluster_id"]');
    const clusterOptions = [...(clusterFilter?.options ?? [])].filter((option) => option.dataset.latitude);
    clusterDrawer?.querySelector('[data-gis-cluster-close]').addEventListener('click', () => clusterDrawer.close());
    const incidentList = root.querySelector('[data-gis-incident-list]');
    const incidentLegend = root.querySelector('[data-gis-incident-legend]');
    const heatmapLayer = new RiskHeatmapLayer();
    let lastPayload = initialData;

    const layerCheckboxes = {
        routes: root.querySelector('[data-gis-layer="routes"]'),
        checkpoints: root.querySelector('[data-gis-layer="checkpoints"]'),
        incidents: root.querySelector('[data-gis-layer="incidents"]'),
        clusters: root.querySelector('[data-gis-layer="clusters"]'),
        heatmap: root.querySelector('[data-gis-layer="heatmap"]'),
    };

    const filterInputs = {
        incident_type_id: root.querySelector('[data-gis-filter="incident_type_id"]'),
        case_status_id: root.querySelector('[data-gis-filter="case_status_id"]'),
        period: root.querySelector('[data-gis-filter="period"]'),
        cluster_id: root.querySelector('[data-gis-filter="cluster_id"]'),
    };

    const resetButton = root.querySelector('[data-gis-reset]');
    const emptyBanner = root.querySelector('[data-gis-empty]');
    const heatmapLegend = root.querySelector('[data-gis-heatmap-legend]');
    const selectedPanel = root.querySelector('[data-gis-selected-incident]');
    const summaryIncidents = root.querySelector('[data-gis-count="incidents"]');
    const summaryRoutes = root.querySelector('[data-gis-count="routes"]');
    const summaryCheckpoints = root.querySelector('[data-gis-count="checkpoints"]');

    const syncLayerVisibility = () => {
        if (layerCheckboxes.clusters?.checked) clustersLayer.addTo(map);
        else clustersLayer.remove();
        if (layerCheckboxes.routes?.checked) {
            if (!map.hasLayer(routesLayer)) map.addLayer(routesLayer);
        } else if (map.hasLayer(routesLayer)) {
            map.removeLayer(routesLayer);
        }

        if (layerCheckboxes.checkpoints?.checked) {
            if (!map.hasLayer(checkpointsLayer)) map.addLayer(checkpointsLayer);
        } else if (map.hasLayer(checkpointsLayer)) {
            map.removeLayer(checkpointsLayer);
        }

        if (layerCheckboxes.incidents?.checked) {
            if (!map.hasLayer(incidentsLayer)) map.addLayer(incidentsLayer);
        } else if (map.hasLayer(incidentsLayer)) {
            map.removeLayer(incidentsLayer);
        }

        if (layerCheckboxes.heatmap?.checked) {
            if (!map.hasLayer(heatmapLayer)) map.addLayer(heatmapLayer);
            if (heatmapLegend) heatmapLegend.hidden = false;
        } else {
            if (map.hasLayer(heatmapLayer)) map.removeLayer(heatmapLayer);
            if (heatmapLegend) heatmapLegend.hidden = true;
        }
    };

    const renderSelectedIncident = (incident) => {
        if (!selectedPanel) {
            return;
        }

        if (!incident) {
            selectedPanel.hidden = true;
            selectedPanel.dataset.selectedId = '';
            selectedPanel.innerHTML = '';
            return;
        }

        const { token } = incidentPalette(incident.type_name);
        const color = `var(${token})`;
        selectedPanel.hidden = false;
        selectedPanel.dataset.selectedId = String(incident.id);
        selectedPanel.innerHTML = `
            <div class="space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="font-mono text-xs font-semibold text-slate-500">${escapeHtml(incident.code)}</span>
                        <h3 class="text-sm font-bold text-slate-900">${escapeHtml(incident.type_name)}</h3>
                    </div>
                    <span class="inline-block h-3 w-3 shrink-0 rounded-full mt-1" style="background:${color}"></span>
                </div>
                <div class="flex flex-wrap gap-1.5 text-xs">
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-semibold text-slate-700">${escapeHtml(incident.status_name)}</span>
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-800">Risiko: ${escapeHtml(incident.risk_name)}</span>
                </div>
                <p class="text-xs text-slate-600 line-clamp-2">${escapeHtml(incident.description)}</p>
                <p class="text-[11px] text-slate-500">${escapeHtml(incident.forest_area_name)} &middot; ${escapeHtml(incident.occurred_at)}</p>
                <a href="${escapeHtml(incident.detail_url)}"
                   data-gis-open-case
                   class="inline-flex w-full items-center justify-center rounded-lg bg-forest-700 px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-forest-800">
                    Buka kasus
                </a>
            </div>
        `;
    };

    document.addEventListener('forestguard:theme', () => heatmapLayer.setPoints(
        lastPayload.heatmap_points || [],
        lastPayload.forest_areas || [],
        lastPayload.incidents || [],
    ));

    const renderMapData = (payload, shouldFitBounds = false) => {
        lastPayload = payload;
        areasLayer.clearLayers();
        routesLayer.clearLayers();
        checkpointsLayer.clearLayers();
        incidentsLayer.clearLayers();
        clustersLayer.clearLayers();

        const bounds = [];

        // 1. Forest area polygons (GeoJSON)
        (payload.forest_areas || []).forEach((area) => {
            if (area.boundary && area.boundary.type === 'Polygon' && Array.isArray(area.boundary.coordinates?.[0])) {
                const latLngs = area.boundary.coordinates[0].map((coord) => [Number(coord[1]), Number(coord[0])]);
                L.polygon(latLngs, {
                    color: 'var(--pine)',
                    weight: 2,
                    fillColor: 'var(--pine)',
                    fillOpacity: 0.12,
                    dashArray: '5, 5',
                    className: 'gis-area-polygon',
                }).bindPopup(`<strong>${escapeHtml(area.name)}</strong><br>Luas: ${escapeHtml(area.area_ha)} ha`)
                    .addTo(areasLayer);

                latLngs.forEach((pt) => bounds.push(pt));
            } else if (Number.isFinite(area.center_lat) && Number.isFinite(area.center_lng)) {
                bounds.push([area.center_lat, area.center_lng]);
            }
        });

        // 2. Patrol routes
        (payload.patrol_routes || []).forEach((route) => {
            if (!Array.isArray(route.points) || route.points.length === 0) {
                return;
            }
            L.polyline(route.points, {
                color: route.is_completed ? 'var(--pine)' : 'var(--info)',
                weight: 4,
                opacity: 0.85,
                className: 'gis-route-line',
            }).bindPopup(`
                <div class="text-xs space-y-1">
                    <strong class="text-slate-900">${escapeHtml(route.code)}</strong> (${escapeHtml(route.status)})<br>
                    <span>Ranger: ${escapeHtml(route.ranger_name)}</span><br>
                    <span>Area: ${escapeHtml(route.forest_area_name)} &middot; ${escapeHtml(route.distance_label)}</span><br>
                    <a href="${escapeHtml(route.detail_url)}" class="inline-block mt-1 font-semibold text-forest-700 underline">Lihat detail patroli</a>
                </div>
            `).addTo(routesLayer);

            route.points.forEach((pt) => bounds.push(pt));
        });

        // 3. Checkpoints
        (payload.checkpoints || []).forEach((cp) => {
            if (!Number.isFinite(cp.lat) || !Number.isFinite(cp.lng)) {
                return;
            }

            const cpIcon = L.divIcon({
                html: `<div data-checkpoint-marker="${escapeHtml(cp.code)}" title="${escapeHtml(cp.name)}" class="flex h-6 w-6 items-center justify-center rounded-full border-2 border-white bg-sky-600 text-[10px] font-bold text-white shadow">CP</div>`,
                className: 'gis-checkpoint-div-icon',
                iconSize: [24, 24],
                iconAnchor: [12, 12],
                popupAnchor: [0, -12],
            });

            L.marker([cp.lat, cp.lng], { icon: cpIcon })
                .bindPopup(`<strong>${escapeHtml(cp.code)} — ${escapeHtml(cp.name)}</strong><br>${escapeHtml(cp.forest_area_name)}`)
                .addTo(checkpointsLayer);

            bounds.push([cp.lat, cp.lng]);
        });

        // 4. Incidents
        const incidents = payload.incidents || [];
        incidents.forEach((incident) => {
            if (!Number.isFinite(incident.lat) || !Number.isFinite(incident.lng)) {
                return;
            }

            const { token, initials } = incidentPalette(incident.type_name);
            const incidentIcon = L.divIcon({
                html: `<button type="button" data-incident-marker="${escapeHtml(incident.code)}" aria-label="Insiden ${escapeHtml(incident.code)}" class="fg-map-pin" data-resolved="${incident.status_name === 'Resolved'}" style="--type-color:var(${token})">${initials}</button>`,
                className: 'gis-incident-div-icon',
                iconSize: [28, 28],
                iconAnchor: [14, 14],
                popupAnchor: [0, -14],
            });

            const marker = L.marker([incident.lat, incident.lng], {
                icon: incidentIcon,
                keyboard: false,
                zIndexOffset: 500,
            });
            marker.bindPopup(`
                <div class="text-xs space-y-1 min-w-[180px]">
                    <div class="font-mono font-semibold text-slate-500">${escapeHtml(incident.code)}</div>
                    <div class="font-bold text-slate-900">${escapeHtml(incident.type_name)}</div>
                    <div class="text-slate-600">Status: <strong>${escapeHtml(incident.status_name)}</strong></div>
                    <div class="text-slate-600">Risiko: ${escapeHtml(incident.risk_name)}</div>
                    <div class="text-slate-500">${escapeHtml(incident.occurred_at)}</div>
                    <a href="${escapeHtml(incident.detail_url)}" data-gis-popup-open-case class="mt-1.5 inline-block rounded bg-forest-700 px-2.5 py-1 text-xs font-semibold text-white no-underline hover:bg-forest-800">Buka kasus</a>
                </div>
            `);
            marker.on('click', () => renderSelectedIncident(incident));
            marker.addTo(incidentsLayer);

            bounds.push([incident.lat, incident.lng]);
        });

        if (incidentList) {
            incidentList.innerHTML = incidents.length ? incidents.map((incident) =>
                `<li><a class="text-pine underline" href="${escapeHtml(incident.detail_url)}">${escapeHtml(incident.code)} · ${escapeHtml(incident.type_name)}</a></li>`,
            ).join('') : '<li>Belum ada insiden untuk filter ini.</li>';
        }
        if (incidentLegend) {
            incidentLegend.innerHTML = [...new Set(incidents.map((incident) => incident.type_name))].map((name) => {
                const { token, initials } = incidentPalette(name);
                return `<span class="flex items-center gap-1.5"><span class="fg-map-key" style="--type-color:var(${token})">${initials}</span>${escapeHtml(name)}</span>`;
            }).join('');
        }
        for (const option of clusterOptions) {
            if (clusterFilter.value && clusterFilter.value !== option.value) continue;
            const { latitude, longitude, count, url } = option.dataset;
            const position = [Number(latitude), Number(longitude)];
            const size = Math.min(48, 26 + Math.sqrt(Number(count)) * 4);
            const highRisk = clusterFilter.value && incidents.some((incident) => /tinggi|kritis/i.test(incident.risk_name));
            const types = new Set(incidents.map((incident) => incident.type_name));
            const token = highRisk ? '--signal' : (clusterFilter.value && types.size === 1 ? incidentPalette([...types][0]).token : '--pine');
            const icon = L.divIcon({
                className: 'fg-map-cluster-wrapper',
                html: `<span class="fg-map-cluster" style="--type-color:var(${token})">${escapeHtml(count)}</span>`,
                iconSize: [size, size], iconAnchor: [size / 2, size / 2],
            });
            L.marker(position, { icon, alt: `Cluster ${option.value}, ${count} laporan` }).addTo(clustersLayer)
                .on('click', () => {
                    if (clusterDrawer.open) return;
                    clusterDrawer.querySelector('[data-gis-cluster-summary]').textContent = option.textContent.trim();
                    clusterDrawer.querySelector('[data-gis-cluster-link]').href = url;
                    clusterDrawer.showModal();
                });
        }

        // 5. Risk Heatmap area zones (locked geographically to forest areas / polygons)
        heatmapLayer.setPoints(payload.heatmap_points || [], payload.forest_areas || [], incidents);

        // Update summary counts & empty notice
        if (summaryIncidents) summaryIncidents.textContent = String(payload.summary?.incidents_count ?? incidents.length);
        if (summaryRoutes) summaryRoutes.textContent = String(payload.summary?.routes_count ?? 0);
        if (summaryCheckpoints) summaryCheckpoints.textContent = String(payload.summary?.checkpoints_count ?? 0);

        if (emptyBanner) {
            emptyBanner.hidden = incidents.length > 0;
        }

        if (incidents.length === 0 || (selectedPanel?.dataset.selectedId && !incidents.some((i) => String(i.id) === selectedPanel.dataset.selectedId))) {
            renderSelectedIncident(null);
        }

        if (shouldFitBounds) {
            if (bounds.length > 0) {
                map.fitBounds(L.latLngBounds(bounds), { padding: [36, 36], maxZoom: 13 });
            } else {
                map.fitBounds(westJavaBounds, { padding: [20, 20] });
            }
        }

        syncLayerVisibility();
    };

    let activeAbort = null;
    const applyFilters = async () => {
        if (!dataUrl) {
            return;
        }

        if (activeAbort) {
            activeAbort.abort();
        }
        activeAbort = new AbortController();

        const params = new URLSearchParams();
        Object.entries(filterInputs).forEach(([key, input]) => {
            if (input && input.value) {
                params.set(key, input.value);
            }
        });

        try {
            const url = params.toString() ? `${dataUrl}?${params.toString()}` : dataUrl;
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: activeAbort.signal,
            });
            if (!response.ok) {
                return;
            }
            const payload = await response.json();
            renderMapData(payload, false);
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.warn('Gagal memperbarui data Peta GIS:', error);
            }
        }
    };

    Object.values(layerCheckboxes).forEach((checkbox) => {
        checkbox?.addEventListener('change', syncLayerVisibility);
    });

    Object.values(filterInputs).forEach((select) => {
        select?.addEventListener('change', applyFilters);
    });

    resetButton?.addEventListener('click', () => {
        Object.values(filterInputs).forEach((select) => {
            if (!select) return;
            select.value = select.name === 'period' ? 'all' : '';
        });
        applyFilters();
    });

    renderMapData(initialData, true);
    window.setTimeout(() => map.invalidateSize(), 150);
}

const gisRoot = document.querySelector('[data-gis-workspace]');

if (gisRoot) {
    initGisMapWorkspace(gisRoot);
}
