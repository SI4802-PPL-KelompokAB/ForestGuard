<?php

// PBI-04: Bagian kode yang mendukung master data dan proteksi akses.

namespace App\Models;

use App\Models\Concerns\HasIncidentsRelation;
use Illuminate\Database\Eloquent\Model;

class CaseStatus extends Model
{
    use HasIncidentsRelation;

    public $timestamps = false;

    protected $fillable = [
        'name',
        'sequence',
        'is_terminal',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_terminal' => 'boolean',
        'sequence' => 'integer',
    ];
}
