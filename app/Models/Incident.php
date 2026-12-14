<?php

namespace App\Models;

use App\Models\Concerns\HasCoordinateCasts;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Incident extends Model
{
    use HasCoordinateCasts, HasFactory;

    public const PENDING_VERIFICATION_STATUSES = ['Reported', 'Under Verification'];

    protected $fillable = [
        'code',
        'client_uuid',
        'reporter_id',
        'incident_type_id',
        'forest_area_id',
        'patrol_id',
        'risk_level_id',
        'case_status_id',
        'description',
        'latitude',
        'longitude',
        'gps_accuracy',
        'occurred_at',
        'reject_reason',
        'resolution_note',
        'resolved_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'gps_accuracy' => 'decimal:2',
        'occurred_at' => 'datetime',
        'resolved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function isReportedBy(User $user): bool
    {
        return (int) $this->reporter_id === (int) $user->id;
    }

    public function hasValidCoordinates(): bool
    {
        return is_numeric($this->latitude)
            && is_numeric($this->longitude)
            && (float) $this->latitude >= -90
            && (float) $this->latitude <= 90
            && (float) $this->longitude >= -180
            && (float) $this->longitude <= 180;
    }

    /** @return array{0: ?float, 1: ?float} */
    public function coordinates(): array
    {
        return [
            $this->latitude !== null ? (float) $this->latitude : null,
            $this->longitude !== null ? (float) $this->longitude : null,
        ];
    }

    public function incidentType(): BelongsTo
    {
        return $this->belongsTo(IncidentType::class);
    }

    public function forestArea(): BelongsTo
    {
        return $this->belongsTo(ForestArea::class);
    }

    public function patrol(): BelongsTo
    {
        return $this->belongsTo(Patrol::class);
    }

    public function riskLevel(): BelongsTo
    {
        return $this->belongsTo(RiskLevel::class);
    }

    public function caseStatus(): BelongsTo
    {
        return $this->belongsTo(CaseStatus::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(StatusHistory::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(IncidentAssignment::class);
    }

    public function investigationUpdates(): HasMany
    {
        return $this->hasMany(InvestigationUpdate::class);
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    public function clusters(): BelongsToMany
    {
        return $this->belongsToMany(IncidentCluster::class, 'incident_cluster_incident');
    }
}
