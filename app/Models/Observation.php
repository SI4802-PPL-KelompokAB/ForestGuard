<?php

namespace App\Models;

use App\Casts\PatrolTimestamp;
use App\Enums\ObservationCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Observation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'client_uuid',
        'patrol_id',
        'category',
        'description',
        'latitude',
        'longitude',
        'observed_at',
        'location_recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => ObservationCategory::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'observed_at' => PatrolTimestamp::class,
            'location_recorded_at' => PatrolTimestamp::class,
        ];
    }

    public function patrol(): BelongsTo
    {
        return $this->belongsTo(Patrol::class);
    }

    public function isOwnedBy(User $ranger): bool
    {
        return $this->patrol?->isOwnedBy($ranger) ?? false;
    }

    /** @return array{0: ?float, 1: ?float} */
    public function coordinates(): array
    {
        return [
            $this->latitude !== null ? (float) $this->latitude : null,
            $this->longitude !== null ? (float) $this->longitude : null,
        ];
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }
}
