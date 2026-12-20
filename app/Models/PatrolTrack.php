<?php

namespace App\Models;

use App\Models\Concerns\HasCoordinateCasts;
use Database\Factories\PatrolTrackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatrolTrack extends Model
{
    use HasCoordinateCasts;

    /** @use HasFactory<PatrolTrackFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'client_uuid',
        'patrol_id',
        'latitude',
        'longitude',
        'recorded_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'recorded_at' => 'datetime',
    ];

    public function patrol(): BelongsTo
    {
        return $this->belongsTo(Patrol::class);
    }

    public function isOwnedBy(User $ranger): bool
    {
        return $this->patrol?->isOwnedBy($ranger) ?? false;
    }
}
