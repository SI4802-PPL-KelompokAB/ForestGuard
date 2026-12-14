<?php

namespace App\Models;

use Database\Factories\InvestigationUpdateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvestigationUpdate extends Model
{
    /** @use HasFactory<InvestigationUpdateFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'client_uuid',
        'incident_id',
        'ranger_id',
        'note',
        'handling_status_id',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function ranger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ranger_id');
    }

    public function isOwnedBy(User $ranger): bool
    {
        return (int) $this->ranger_id === (int) $ranger->id;
    }

    /** @return array{0: ?float, 1: ?float} */
    public function coordinates(): array
    {
        return $this->incident?->coordinates() ?? [null, null];
    }

    public function handlingStatus(): BelongsTo
    {
        return $this->belongsTo(CaseStatus::class, 'handling_status_id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class, 'update_id');
    }
}
