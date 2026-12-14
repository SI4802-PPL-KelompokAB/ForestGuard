<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

use App\Models\IncidentType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateIncidentTypeRequest extends StoreIncidentTypeRequest
{
    protected function nameUniqueRule(): Unique
    {
        /** @var IncidentType|null $incidentType */
        $incidentType = $this->route('incident_type');

        return Rule::unique('incident_types', 'name')->ignore($incidentType?->id);
    }
}
