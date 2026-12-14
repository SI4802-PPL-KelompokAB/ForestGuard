<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreCheckpointRequest extends AdminMasterRequest
{
    protected function codeUniqueRule(): Unique
    {
        return Rule::unique('checkpoints', 'code');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'forest_area_id' => ['required', 'integer', Rule::exists('forest_areas', 'id')->whereNull('deleted_at')],
            'code' => ['required', 'string', 'max:50', $this->codeUniqueRule()],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            ...$this->coordinateRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'forest_area_id' => 'kawasan hutan',
            'code' => 'kode checkpoint',
            'name' => 'nama checkpoint',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = $this->coordinateMessages();
        $messages['forest_area_id.required'] = 'Kawasan hutan wajib dipilih.';
        $messages['forest_area_id.exists'] = 'Kawasan hutan yang dipilih tidak valid atau sudah dihapus.';
        $messages['code.required'] = 'Kode checkpoint wajib diisi.';
        $messages['code.unique'] = 'Kode checkpoint sudah digunakan.';
        $messages['name.required'] = 'Nama checkpoint wajib diisi.';
        $messages['name.min'] = 'Nama checkpoint minimal 3 karakter.';

        return $messages;
    }
}
