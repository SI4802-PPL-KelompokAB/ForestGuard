<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

class StoreForestAreaRequest extends AdminMasterRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'area_ha' => ['required', 'numeric', 'gt:0'],
            'boundary' => ['nullable', 'json'],
        ], $this->coordinateRules('center_lat', 'center_lng'));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama kawasan',
            'description' => 'deskripsi',
            'area_ha' => 'luas kawasan (hektar)',
            'center_lat' => 'latitude pusat',
            'center_lng' => 'longitude pusat',
            'boundary' => 'batas kawasan (GeoJSON)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge($this->flattenFieldMessages([
            'name' => [
                'required' => 'Nama kawasan wajib diisi.',
                'min' => 'Nama kawasan minimal 3 karakter.',
            ],
            'area_ha' => [
                'required' => 'Luas kawasan wajib diisi.',
                'numeric' => 'Luas kawasan harus berupa angka.',
                'gt' => 'Luas kawasan harus lebih besar dari 0 hektar.',
            ],
            'boundary' => [
                'json' => 'Format batas kawasan harus berupa JSON GeoJSON yang valid.',
            ],
        ]), $this->coordinateMessages('center_lat', 'center_lng', 'Latitude pusat', 'Longitude pusat'));
    }

    /**
     * Menyiapkan payload atribut kawasan hutan tervalidasi termasuk GeoJSON boundary.
     *
     * @return array<string, mixed>
     */
    public function forestAreaPayload(bool $defaultNullBoundary = false): array
    {
        $data = $this->safe()->only([
            'name',
            'description',
            'area_ha',
            'center_lat',
            'center_lng',
        ]);

        if ($this->filled('boundary')) {
            $data['boundary'] = json_decode((string) $this->input('boundary'), true);
        } elseif ($defaultNullBoundary) {
            $data['boundary'] = null;
        }

        return $data;
    }
}
