<?php

namespace App\Models\Concerns;

trait HasCoordinateCasts
{
    protected function initializeHasCoordinateCasts(): void
    {
        $this->mergeCasts([
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ]);
    }
}
