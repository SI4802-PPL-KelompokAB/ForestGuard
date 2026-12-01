<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignIncidentRangersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rangerRoleId = Role::query()->where('name', Role::RANGER)->value('id');

        return [
            'ranger_ids' => ['required', 'array', 'min:1'],
            'ranger_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('users', 'id')
                    ->where('is_active', true)
                    ->where('role_id', $rangerRoleId)
                    ->whereNull('deleted_at'),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ranger_ids.required' => 'Minimal satu Ranger harus dipilih.',
            'ranger_ids.min' => 'Minimal satu Ranger harus dipilih.',
            'ranger_ids.*.exists' => 'Terdapat petugas yang dipilih tidak valid atau sudah tidak aktif.',
            'ranger_ids.*.distinct' => 'Petugas yang sama tidak boleh dipilih lebih dari sekali.',
        ];
    }
}
