<?php

namespace App\Models\Concerns;

use App\Models\Incident;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasIncidentsRelation
{
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }
}
