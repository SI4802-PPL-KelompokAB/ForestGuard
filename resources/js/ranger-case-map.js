import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const mapElement = document.querySelector('#ranger-case-map');
const dataElement = document.querySelector('#ranger-case-map-data');

if (mapElement && dataElement) {
    const data = JSON.parse(dataElement.textContent || '{}');
    const latitude = Number(data.latitude);
    const longitude = Number(data.longitude);

    if (Number.isFinite(latitude) && Number.isFinite(longitude)) {
        const map = L.map(mapElement).setView([latitude, longitude], 16);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(map);

        L.marker([latitude, longitude])
            .addTo(map)
            .bindPopup(data.code || 'Lokasi kasus');

        window.setTimeout(() => map.invalidateSize(), 0);
    }
}
