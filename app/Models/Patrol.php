<?php

namespace App\Models;

use App\Casts\PatrolTimestamp;
use App\Enums\PatrolStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patrol extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'code',
        'client_uuid',
        'ranger_id',
        'forest_area_id',
        'created_by',
        'scheduled_at',
        'started_at',
        'ended_at',
        'total_distance_km',
        'status',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'client_uuid' => 'string',
            'scheduled_at' => PatrolTimestamp::class,
            'started_at' => PatrolTimestamp::class,
            'ended_at' => PatrolTimestamp::class,
            'total_distance_km' => 'decimal:3',
            'status' => PatrolStatus::class,
            'created_at' => PatrolTimestamp::class,
        ];
    }

    public function ranger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ranger_id')->withTrashed();
    }

    public function isOwnedBy(User $ranger): bool
    {
        return (int) $this->ranger_id === (int) $ranger->id;
    }

    public function durationSeconds(): ?int
    {
        if ($this->started_at === null) {
            return null;
        }

        return max(0, ($this->ended_at?->getTimestamp() ?? now('UTC')->getTimestamp()) - $this->started_at->getTimestamp());
    }

    public function formattedDuration(): string
    {
        $seconds = $this->durationSeconds();

        if ($seconds === null) {
            return '—';
        }

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    public function formattedDistanceKm(): string
    {
        if ($this->total_distance_km === null) {
            return '—';
        }

        $trimmed = rtrim(rtrim(number_format((float) $this->total_distance_km, 3, ',', '.'), '0'), ',');
        $display = str_contains($trimmed, ',') ? $trimmed : $trimmed.',0';

        return $display.' km';
    }

    /** @return array{id: int, code: string, status: string, started_at: ?string, ended_at: ?string, duration_seconds: ?int, total_distance_km: ?string} */
    public function executionState(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'started_at' => $this->started_at?->toISOString(),
            'ended_at' => $this->ended_at?->toISOString(),
            'duration_seconds' => $this->durationSeconds(),
            'total_distance_km' => $this->total_distance_km,
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function forestArea(): BelongsTo
    {
        return $this->belongsTo(ForestArea::class)->withTrashed();
    }

    public function patrolCheckpoints(): HasMany
    {
        return $this->hasMany(PatrolCheckpoint::class)->orderBy('sequence');
    }

    public function tracks(): HasMany
    {
        return $this->hasMany(PatrolTrack::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }
}
