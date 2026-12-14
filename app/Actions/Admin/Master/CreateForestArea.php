<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Actions\Admin\Master;

use App\Http\Requests\Admin\Master\StoreForestAreaRequest;
use App\Models\ForestArea;
use Illuminate\Support\Facades\DB;

class CreateForestArea
{
    public function handle(StoreForestAreaRequest $request): ForestArea
    {
        return DB::transaction(fn (): ForestArea => ForestArea::create(
            $request->forestAreaPayload(defaultNullBoundary: false)
        ));
    }
}
