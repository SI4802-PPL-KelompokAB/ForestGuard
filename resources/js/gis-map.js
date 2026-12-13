import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

import { incidentPalette, themeColor } from './incident-palette';

const RiskHeatmapLayer = L.Layer.extend({
    initialize(points = [], options = {}) {
        this._points = points;
        this._radius = options.radius ?? 34;
        this._blur = options.blur ?? 20;
    },

    setPoints(points) {
        this._points = Array.isArray(points) ? points : [];
        this._redraw();
    },

    onAdd(map) {
        this._map = map;
        if (!this._canvas) {
            this._canvas = L.DomUtil.create('canvas', 'leaflet-heatmap-layer');
            this._canvas.setAttribute('data-heatmap-canvas', 'true');
            this._canvas.style.position = 'absolute';
            this._canvas.style.top = '0';
            this._canvas.style.left = '0';
            this._canvas.style.pointerEvents = 'none';
            this._canvas.style.zIndex = '350';
        }
        map.getPanes().overlayPane.appendChild(this._canvas);
        map.on('moveend zoomend resize', this._redraw, this);
        this._redraw();
    },

    onRemove(map) {
        if (this._canvas && this._canvas.parentNode) {
            this._canvas.parentNode.removeChild(this._canvas);
        }
        map.off('moveend zoomend resize', this._redraw, this);
        this._map = null;
    },

    _redraw() {
        if (!this._map || !this._canvas) {
            return;
        }

        const size = this._map.getSize();
        const topLeft = this._map.containerPointToLayerPoint([0, 0]);
        L.DomUtil.setPosition(this._canvas, topLeft);

        this._canvas.width = Math.max(1, size.x);
        this._canvas.height = Math.max(1, size.y);
        this._canvas.dataset.pointsCount = String(this._points.length);

        const ctx = this._canvas.getContext('2d', { willReadFrequently: true });
        if (!ctx) {
            return;
        }

        ctx.clearRect(0, 0, this._canvas.width, this._canvas.height);

        if (this._points.length === 0) {
            return;
        }

        // Draw grayscale alpha intensity map first
        const radius = this._radius;
        this._points.forEach((pt) => {
            const lat = Number(pt[0]);
            const lng = Number(pt[1]);
            const weight = Math.max(0.2, Math.min(1, Number(pt[2] ?? 0.5)));

            if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
                return;
            }

            const pixel = this._map.latLngToContainerPoint([lat, lng]);
            const grad = ctx.createRadialGradient(pixel.x, pixel.y, 0, pixel.x, pixel.y, radius);
            grad.addColorStop(0, `rgba(0, 0, 0, ${0.45 + weight * 0.45})`);
            grad.addColorStop(0.5, `rgba(0, 0, 0, ${0.22 * weight})`);
            grad.addColorStop(1, 'rgba(0, 0, 0, 0)');

            ctx.fillStyle = grad;
            ctx.beginPath();
            ctx.arc(pixel.x, pixel.y, radius, 0, Math.PI * 2);
            ctx.fill();
        });

        // Tint density with the current theme’s signal color.
        const image = ctx.getImageData(0, 0, this._canvas.width, this._canvas.height);
        const data = image.data;
        const signal = themeColor('--signal');
        const [red, green, blue] = signal.slice(1).match(/../g).map((value) => parseInt(value, 16));

        for (let i = 0; i < data.length; i += 4) {
            const alpha = data[i + 3];
            if (alpha === 0) {
                continue;
            }

            data[i] = red;
            data[i + 1] = green;
            data[i + 2] = blue;
            data[i + 3] = Math.min(210, Math.round(alpha * 0.85));
        }

        ctx.putImageData(image, 0, 0);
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
    const heatmapLayer = new RiskHeatmapLayer([], { radius: 36 });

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

    document.addEventListener('forestguard:theme', () => heatmapLayer.setPoints(heatmapLayer._points));

    const renderMapData = (payload, shouldFitBounds = false) => {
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

        // 5. Risk Heatmap points
        heatmapLayer.setPoints(payload.heatmap_points || []);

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
