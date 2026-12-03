<?php

namespace App\Models;

use App\Models\Concerns\NormalizesPassCredentials;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentTemporaryPass extends Model
{
    use HasFactory;
    use NormalizesPassCredentials;

    protected $fillable = [
        'student_name',
        'id_type',
        'id_number',
        'visiting_department',
        'reason',
        'rfid_tag',
        'removed_at',
    ];

    protected function casts(): array
    {
        return [
            'removed_at' => 'datetime',
        ];
    }

    /** @return HasMany<EntryLog, $this> */
    public function entryLogs(): HasMany
    {
        return $this->hasMany(EntryLog::class, 'card_uid', 'rfid_tag');
    }

    public function isActive(): bool
    {
        return is_null($this->removed_at);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('removed_at');
    }
}
