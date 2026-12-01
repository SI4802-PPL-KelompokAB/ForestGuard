<?php

namespace App\Http\Requests\Ranger;

use Illuminate\Foundation\Http\FormRequest;

class SubmitInvestigationUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isRanger() ?? false;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'note' => ['required', 'string', 'min:1', 'max:1000'],
            'handling_status_id' => ['required', 'integer', 'exists:case_statuses,id'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:5120'],
        ];
    }

    public function attributes(): array
    {
        return [
            'note' => 'Hasil investigasi',
            'handling_status_id' => 'Status penanganan',
            'photo' => 'Foto bukti tambahan',
        ];
    }

    public function messages(): array
    {
        return [
            'note.required' => 'Hasil investigasi wajib diisi.',
            'photo.uploaded' => 'Ukuran foto bukti tambahan maksimal 5 MB.',
            'photo.mimes' => 'Foto bukti tambahan harus berformat JPG, JPEG, atau PNG.',
            'photo.mimetypes' => 'Foto bukti tambahan harus berformat JPG, JPEG, atau PNG.',
            'photo.max' => 'Ukuran foto bukti tambahan maksimal 5 MB.',
        ];
    }
}
