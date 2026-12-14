<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreIncidentTypeRequest extends AdminMasterRequest
{
    protected function nameUniqueRule(): Unique
    {
        return Rule::unique('incident_types', 'name');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:255', $this->nameUniqueRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'nama tipe insiden'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->flattenFieldMessages([
            'name' => [
                'required' => 'Nama tipe insiden wajib diisi.',
                'min' => 'Nama tipe insiden minimal 3 karakter.',
                'unique' => 'Nama tipe insiden sudah digunakan.',
            ],
        ]);
    }
}
