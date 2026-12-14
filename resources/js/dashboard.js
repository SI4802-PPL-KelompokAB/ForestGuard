import L from 'leaflet';
import { incidentPalette, themeColor } from './incident-palette';

const mapElement = document.getElementById('dashboard-map');
if (mapElement) {
    const map = L.map(mapElement).setView([-7.0, 107.6], 8);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors',
        maxZoom: 18,
    }).addTo(map);

    const { points = [], cluster } = window.dashboardMapData ?? {};
    for (const point of points) {
        const { token, initials } = incidentPalette(point.type);
        const icon = L.divIcon({
            className: 'fg-map-pin-wrapper',
            html: `<span class="fg-map-pin" style="--type-color:var(${token})">${initials}</span>`,
            iconSize: [28, 28],
        });
        const description = document.createElement('span');
        description.textContent = `${point.code} · ${point.type}`;
        L.marker([point.lat, point.lng], { icon, alt: description.textContent })
            .bindPopup(description)
            .addTo(map);
    }

    if (cluster) {
        L.circle([cluster.lat, cluster.lng], {
            radius: cluster.radius_km * 1000,
            className: 'fg-map-cluster-radius',
            fillOpacity: .15,
            weight: 2,
        }).addTo(map);
        map.setView([cluster.lat, cluster.lng], 11);
    } else if (points.length) {
        map.fitBounds(points.map(({ lat, lng }) => [lat, lng]), { padding: [24, 24], maxZoom: 14 });
    }
}

const chartData = window.dashboardChartsData;
if (chartData) {
    const charts = new Map();
    const render = (id, items, horizontal) => {
        const canvas = document.getElementById(id);
        if (!canvas || !items?.length) return;
        const color = themeColor('--pine');
        const ink = themeColor('--ink');
        const muted = themeColor('--ink2');
        const grid = themeColor('--line2');
        const font = { family: 'Public Sans', size: 12 };
        const values = items.map(({ total }) => Number(total) || 0);
        const labels = items.map(({ label }) => String(label ?? ''));
        const categoryColors = labels.map((label) => themeColor(incidentPalette(label).token));
        const context = canvas.getContext('2d');

        if (window.Chart) {
            charts.get(id)?.destroy();
            charts.set(id, new window.Chart(context, {
                type: horizontal ? 'bar' : 'line',
                data: {
                    labels,
                    datasets: [{
                        data: values,
                        backgroundColor: horizontal ? categoryColors : color,
                        borderColor: color,
                        borderRadius: 4,
                        tension: .25,
                    }],
                },
                options: {
                    animation: false,
                    indexAxis: horizontal ? 'y' : 'x',
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { backgroundColor: ink, titleColor: themeColor('--raised'), bodyColor: themeColor('--raised'), titleFont: font, bodyFont: font } },
                    scales: Object.fromEntries(['x', 'y'].map((axis) => [axis, {
                        beginAtZero: true, border: { display: false }, grid: { color: grid },
                        ticks: { precision: 0, color: muted, font },
                    }])),
                },
            }));
        } else {
            const width = canvas.parentElement.clientWidth;
            const height = canvas.parentElement.clientHeight;
            const peak = Math.max(...values, 1);
            canvas.width = width;
            canvas.height = height;
            context.font = '12px "Public Sans", sans-serif';
            if (horizontal) {
                const labelWidth = Math.min(width * .43, 142);
                const row = height / values.length;
                values.forEach((value, index) => {
                    const y = row * index + row / 2;
                    context.fillStyle = muted;
                    context.fillText(labels[index], 2, y + 4, labelWidth - 7);
                    context.fillStyle = categoryColors[index];
                    context.fillRect(labelWidth, y - 6, (width - labelWidth - 28) * value / peak, 12);
                    context.fillStyle = ink;
                    context.fillText(String(value), width - 23, y + 4);
                });
            } else {
                context.strokeStyle = color;
                context.lineWidth = 2;
                context.beginPath();
                values.forEach((value, index) => {
                    const x = 18 + (width - 36) * index / Math.max(1, values.length - 1);
                    const y = height - 30 - (height - 52) * value / peak;
                    if (index === 0) context.moveTo(x, y);
                    else context.lineTo(x, y);
                    context.fillStyle = muted;
                    context.textAlign = 'center';
                    context.fillText(labels[index], x, height - 9, Math.max(25, (width - 24) / values.length - 5));
                    context.fillText(String(value), x, y - 8);
                });
                context.stroke();
            }
        }
        canvas.dataset.chartRendered = 'true';
    };

    const renderCharts = () => {
        render('insiden-kategori-chart', chartData.categories, true);
        render('laporan-7hari-chart', chartData.last7Days, false);
    };
    renderCharts();
    document.addEventListener('forestguard:theme', renderCharts);
    if (!window.Chart) window.addEventListener('resize', renderCharts, { passive: true });
}
