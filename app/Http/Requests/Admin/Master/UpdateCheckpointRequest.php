<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Http\Requests\Admin\Master;

use App\Models\Checkpoint;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateCheckpointRequest extends StoreCheckpointRequest
{
    protected function codeUniqueRule(): Unique
    {
        /** @var Checkpoint|null $checkpoint */
        $checkpoint = $this->route('checkpoint');

        return Rule::unique('checkpoints', 'code')->ignore($checkpoint?->id);
    }
}
