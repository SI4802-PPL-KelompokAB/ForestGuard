<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectIncidentClusterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() && $this->user()->isUsable();
    }

    public function rules(): array
    {
        return [
            'operation' => ['required', Rule::in(['merge', 'split', 'move'])],
            'target_cluster_id' => ['nullable', 'required_if:operation,merge,move', 'prohibited_if:operation,split', 'integer', 'min:1'],
            'incident_ids' => ['required_if:operation,split,move', 'prohibited_if:operation,merge', 'array', 'list', 'min:1'],
            'incident_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'revision' => ['required', 'integer', 'min:0'],
            'confirmation' => ['nullable', 'string', 'max:8192'],
            'ranger_id' => ['nullable', Rule::prohibitedIf(fn (): bool => ! $this->filled('confirmation')), 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'operation.required' => 'Pilih tindakan pengelolaan cluster.',
            'target_cluster_id.required_if' => 'Pilih cluster tujuan.',
            'incident_ids.required_if' => 'Pilih minimal satu laporan anggota.',
        ];
    }
}
