<?php

// PBI-04: Kelas dasar FormRequest untuk manajemen data master oleh Admin.

namespace App\Http\Requests\Admin\Master;

use App\Http\Requests\Concerns\HasCoordinateRules;
use Illuminate\Foundation\Http\FormRequest;

abstract class AdminMasterRequest extends FormRequest
{
    use HasCoordinateRules;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }
}
