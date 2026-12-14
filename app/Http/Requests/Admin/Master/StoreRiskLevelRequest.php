<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreRiskLevelRequest extends AdminMasterRequest
{
    protected function nameUniqueRule(): Unique
    {
        return Rule::unique('risk_levels', 'name');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255', $this->nameUniqueRule()],
            'sort_order' => ['required', 'integer', 'min:1'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama tingkat risiko',
            'sort_order' => 'bobot / urutan prioritas',
            'is_active' => 'status aktif',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->flattenFieldMessages([
            'name' => [
                'required' => 'Nama tingkat risiko wajib diisi.',
                'unique' => 'Nama tingkat risiko sudah digunakan.',
            ],
            'sort_order' => [
                'required' => 'Bobot / urutan prioritas wajib diisi.',
                'min' => 'Bobot / urutan prioritas minimal 1.',
            ],
        ]);
    }
}
