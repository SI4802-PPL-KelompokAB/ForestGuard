<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// ## [PBI-14] Satpam validasi form penugasan Ranger oleh Admin
class AssignIncidentRangersRequest extends FormRequest
{
    // ## Cek apakah user yang mengirim form adalah Admin
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    // ## Aturan validasi: wajib pilih minimal 1 Ranger aktif, tidak boleh duplikat, dan catatan maksimal 1000 huruf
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
    // ## Pesan error bahasa Indonesia yang muncul di layar kalau validasi gagal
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
