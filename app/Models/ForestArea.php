<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Models;

use App\Models\Concerns\HasIncidentsRelation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForestArea extends Model
{
    use HasFactory, HasIncidentsRelation, SoftDeletes;

    public $timestamps = false;

    protected $fillable = [
        'name',
        'description',
        'area_ha',
        'boundary',
        'center_lat',
        'center_lng',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'area_ha' => 'decimal:2',
        'boundary' => 'array',
        'center_lat' => 'decimal:7',
        'center_lng' => 'decimal:7',
    ];

    public function checkpoints(): HasMany
    {
        return $this->hasMany(Checkpoint::class);
    }

    public function patrols(): HasMany
    {
        return $this->hasMany(Patrol::class);
    }
}
