@props([
    'latitude' => null,
    'longitude' => null,
    'accuracy' => null,
    'label' => 'Titik Koordinat Lokasi Kejadian (GPS)',
    'showAccuracy' => true,
])

@php
    $initialLatitude = is_numeric($latitude) ? (float) $latitude : null;
    $initialLongitude = is_numeric($longitude) ? (float) $longitude : null;
    $initialAccuracy = is_numeric($accuracy) ? (float) $accuracy : null;
@endphp

<div class="location-picker rounded-xl border border-line bg-canvas p-4" data-location-picker data-default-lat="-6.917464" data-default-lng="107.619123" data-default-accuracy="{{ $initialAccuracy ?? '' }}"
     data-coverage-south="{{ \App\Support\GeoLocationValidator::WEST_JAVA_MIN_LAT }}"
     data-coverage-north="{{ \App\Support\GeoLocationValidator::WEST_JAVA_MAX_LAT }}"
     data-coverage-west="{{ \App\Support\GeoLocationValidator::WEST_JAVA_MIN_LNG }}"
     data-coverage-east="{{ \App\Support\GeoLocationValidator::WEST_JAVA_MAX_LNG }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <span class="min-w-0 text-sm font-semibold text-slate-800">{{ $label }} <span class="text-red-500">*</span></span>
        <x-ui.filter-bar role="group" aria-label="Cara memilih lokasi">
            <x-ui.btn id="btnGetLocation" data-location-btn-get variant="pri" size="sm" title="Gunakan GPS">
                <x-ui.icon name="crosshair" size="16" /> Ambil Lokasi Saat Ini
            </x-ui.btn>
            <x-ui.btn data-location-btn-map size="sm">
                <x-ui.icon name="map" size="16" /> Pilih di peta
            </x-ui.btn>
        </x-ui.filter-bar>
    </div>

    <div class="fg-location-map mt-3" data-location-map-panel>
        <div id="location-map" data-location-map class="w-full" aria-label="Peta pemilihan koordinat kejadian" tabindex="0"></div>
        <span class="fg-location-crosshair" aria-hidden="true"><x-ui.icon name="crosshair" size="22" /></span>
    </div>
    <x-ui.empty-state title="Peta tidak tersedia offline" icon="wifi-off" data-location-offline class="mt-3" hidden>
        <p>Gunakan GPS atau isikan koordinat secara manual.</p>
    </x-ui.empty-state>
    <p data-location-outside hidden role="status" class="fg-field__error">Titik koordinat berada di luar cakupan Jawa Barat.</p>

    <div class="mt-3 grid grid-cols-1 gap-3 {{ $showAccuracy ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
        <div>
            <label for="latitude" class="mb-1 block text-xs font-medium text-slate-600">Lintang</label>
            <input type="number" step="any" name="latitude" id="latitude" data-location-lat value="{{ old('latitude', $initialLatitude) }}" placeholder="-6.7574000" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-forest-600 focus:ring-forest-500" required>
        </div>
        <div>
            <label for="longitude" class="mb-1 block text-xs font-medium text-slate-600">Bujur</label>
            <input type="number" step="any" name="longitude" id="longitude" data-location-lng value="{{ old('longitude', $initialLongitude) }}" placeholder="107.6199200" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-forest-600 focus:ring-forest-500" required>
        </div>
        @if ($showAccuracy)
            <div>
                <label for="gps_accuracy" class="mb-1 block text-xs font-medium text-slate-600">Akurasi GPS (m)</label>
                <input type="number" step="any" min="0" name="gps_accuracy" id="gps_accuracy" data-location-accuracy value="{{ old('gps_accuracy', $initialAccuracy) }}" placeholder="15" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-forest-600 focus:ring-forest-500">
            </div>
        @endif
    </div>

    <p id="gpsStatus" data-location-status role="status" class="mt-2 text-xs text-slate-500">Pilih lokasi dengan pin pada peta atau ambil lokasi perangkat.</p>
</div>
