<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SimLoad extends Model
{
    use HasFactory;

    /** @var array<int, string> */
    public const CARRIERS = ['Globe', 'Smart', 'DITO', 'TNT', 'GOMO'];

    protected $fillable = [
        'loaded_at',
        'carrier',
        'amount',
        'description',
        'expires_at',
        'recorded_by',
        'source',
        'source_ref',
    ];

    protected function casts(): array
    {
        return [
            'loaded_at' => 'datetime',
            'expires_at' => 'date',
            'amount' => 'decimal:2',
        ];
    }
}
