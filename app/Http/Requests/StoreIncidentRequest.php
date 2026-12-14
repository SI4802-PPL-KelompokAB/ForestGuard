<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\HasCoordinateRules;
use App\Rules\WithinWestJavaBounds;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreIncidentRequest extends FormRequest
{
    use HasCoordinateRules;

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isUsable();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge([
            'client_uuid' => ['required', 'uuid'],
            'incident_type_id' => ['required', 'integer', 'exists:incident_types,id,deleted_at,NULL'],
            'forest_area_id' => ['required', 'integer', 'exists:forest_areas,id,deleted_at,NULL'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'description' => ['required', 'string', 'min:15', 'max:2000'],
            'gps_accuracy' => ['nullable', 'numeric', 'min:0'],
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'patrol_id' => ['nullable', 'integer', 'exists:patrols,id'],
        ], $this->coordinateRules('latitude', 'longitude', [new WithinWestJavaBounds]));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge($this->flattenFieldMessages([
            'client_uuid' => [
                'required' => 'Client UUID wajib disertakan.',
                'uuid' => 'Format Client UUID tidak valid.',
            ],
            'incident_type_id' => [
                'required' => 'Kategori insiden wajib dipilih.',
                'exists' => 'Kategori insiden tidak valid.',
            ],
            'forest_area_id' => [
                'required' => 'Kawasan hutan wajib dipilih.',
                'exists' => 'Kawasan hutan tidak valid.',
            ],
            'occurred_at' => [
                'required' => 'Waktu kejadian wajib diisi.',
                'before_or_equal' => 'Waktu kejadian tidak boleh melebihi waktu sekarang.',
            ],
            'description' => [
                'required' => 'Deskripsi laporan wajib diisi.',
                'min' => 'Uraian kejadian minimal harus 15 karakter.',
                'max' => 'Deskripsi laporan maksimal 2000 karakter.',
            ],
            'gps_accuracy' => [
                'min' => 'Akurasi GPS tidak boleh bernilai negatif.',
            ],
            'photo' => [
                'required' => 'File foto bukti wajib dilampirkan.',
                'image' => 'File bukti harus berupa format gambar (jpeg, png, jpg).',
                'mimes' => 'File bukti harus berupa format gambar (jpeg, png, jpg).',
                'max' => 'Ukuran file foto bukti maksimal 5MB.',
            ],
        ]), $this->incidentCoordinateMessages());
    }
}
