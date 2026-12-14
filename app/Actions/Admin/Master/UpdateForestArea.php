<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Actions\Admin\Master;

use App\Http\Requests\Admin\Master\UpdateForestAreaRequest;
use App\Models\ForestArea;
use Illuminate\Support\Facades\DB;

class UpdateForestArea
{
    public function handle(UpdateForestAreaRequest $request, ForestArea $forestArea): ForestArea
    {
        return DB::transaction(function () use ($request, $forestArea): ForestArea {
            $forestArea->update($request->forestAreaPayload(defaultNullBoundary: true));

            return $forestArea;
        });
    }
}
