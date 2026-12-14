<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

use App\Models\RiskLevel;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateRiskLevelRequest extends StoreRiskLevelRequest
{
    protected function nameUniqueRule(): Unique
    {
        /** @var RiskLevel|null $riskLevel */
        $riskLevel = $this->route('risk_level');

        return Rule::unique('risk_levels', 'name')->ignore($riskLevel?->id);
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var RiskLevel|null $riskLevel */
                $riskLevel = $this->route('risk_level');

                if (! $this->boolean('is_active') && $riskLevel instanceof RiskLevel && $riskLevel->is_active && ! $riskLevel->hasOtherActiveLevels()) {
                    $validator->errors()->add('is_active', 'Tidak dapat menonaktifkan tingkat risiko ini karena minimal harus ada satu tingkat risiko yang aktif.');
                }
            },
        ];
    }
}
