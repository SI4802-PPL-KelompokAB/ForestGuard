<?php

namespace App\Http\Requests\Concerns;

trait HasCoordinateRules
{
    /**
     * Aturan validasi koordinat latitude dan longitude standar.
     *
     * @param  array<int, mixed>  $extraLatRules
     * @return array<string, array<int, mixed>>
     */
    protected function coordinateRules(
        string $latField = 'latitude',
        string $lngField = 'longitude',
        array $extraLatRules = [],
    ): array {
        return [
            $latField => ['required', 'numeric', 'between:-90,90', ...$extraLatRules],
            $lngField => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * Pesan validasi standar untuk field koordinat.
     *
     * @return array<string, string>
     */
    protected function coordinateMessages(
        string $latField = 'latitude',
        string $lngField = 'longitude',
        string $latLabel = 'Latitude',
        string $lngLabel = 'Longitude',
    ): array {
        return [
            "{$latField}.required" => "{$latLabel} wajib diisi.",
            "{$latField}.between" => "{$latLabel} harus berada di antara -90 dan 90.",
            "{$lngField}.required" => "{$lngLabel} wajib diisi.",
            "{$lngField}.between" => "{$lngLabel} harus berada di antara -180 dan 180.",
        ];
    }

    /**
     * Pesan validasi lokasi GPS kejadian atau observasi lapangan.
     *
     * @return array<string, string>
     */
    protected function incidentCoordinateMessages(): array
    {
        $message = 'Lokasi kejadian belum ditentukan. Ambil lokasi GPS atau pilih titik pada peta.';
        $messages = [];

        foreach (['latitude', 'longitude'] as $field) {
            foreach (['required', 'numeric', 'between'] as $rule) {
                $messages["{$field}.{$rule}"] = $message;
            }
        }

        return $messages;
    }

    /**
     * Meratakan peta pesan per-field menjadi kunci 'field.rule'.
     *
     * @param  array<string, array<string, string>>  $grouped
     * @return array<string, string>
     */
    protected function flattenFieldMessages(array $grouped): array
    {
        $flat = [];

        foreach ($grouped as $field => $rules) {
            foreach ($rules as $rule => $message) {
                $flat["{$field}.{$rule}"] = $message;
            }
        }

        return $flat;
    }
}
