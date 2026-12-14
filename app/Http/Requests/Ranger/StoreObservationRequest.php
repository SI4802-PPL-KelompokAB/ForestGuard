<?php

namespace App\Http\Requests\Ranger;

use App\Enums\ObservationCategory;
use App\Http\Requests\Concerns\HasCoordinateRules;
use App\Http\Requests\StoreEvidenceRequest;
use Illuminate\Validation\Rule;

class StoreObservationRequest extends StoreEvidenceRequest
{
    use HasCoordinateRules;

    public function authorize(): bool
    {
        if (! parent::authorize() || ! $this->user()->isRanger()) {
            return false;
        }

        $this->user()->patrols()->findOrFail($this->route('patrol'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $photoRules = parent::rules()['photo'];
        $photoRules[0] = 'nullable';

        return array_merge([
            'client_uuid' => ['required', 'uuid'],
            'category' => ['required', Rule::enum(ObservationCategory::class)],
            'description' => ['required', 'string', 'min:5'],
            'location_recorded_at' => ['required', 'date', 'before_or_equal:now'],
            'photo' => $photoRules,
        ], $this->coordinateRules());
    }

    public function fileField(): string
    {
        return 'photo';
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return array_merge(
            parent::messages(),
            $this->flattenFieldMessages([
                'description' => [
                    'required' => 'Catatan observasi wajib diisi.',
                    'min' => 'Catatan observasi minimal 5 karakter setelah trim.',
                ],
                'category' => [
                    'required' => 'Kategori observasi wajib dipilih.',
                    'Illuminate\\Validation\\Rules\\Enum' => 'Kategori observasi tidak valid.',
                ],
                'location_recorded_at' => [
                    'required' => 'Waktu pengambilan lokasi GPS wajib disertakan.',
                    'before_or_equal' => 'Waktu pengambilan lokasi GPS tidak boleh di masa depan.',
                ],
            ]),
            $this->incidentCoordinateMessages(),
        );
    }
}
