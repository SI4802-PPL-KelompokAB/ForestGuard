<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Models;

use App\Models\Concerns\HasIncidentsRelation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class RiskLevel extends Model
{
    use HasIncidentsRelation;

    public $timestamps = false;

    protected $fillable = [
        'name',
        'sort_order',
        'is_active',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (RiskLevel $riskLevel): void {
            if ($riskLevel->isDirty(['name', 'sort_order', 'is_active'])) {
                $riskLevel->revision = Str::uuid()->toString();
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function hasOtherActiveLevels(): bool
    {
        return static::query()
            ->where('is_active', true)
            ->where('id', '!=', $this->id)
            ->exists();
    }
}
