<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GsmStatus extends Model
{
    use HasFactory;

    public const DEVICE = 'gate-controller';

    protected $fillable = [
        'device',
        'modem_ready',
        'sim_status',
        'signal',
        'carrier',
        'balance',
        'balance_checked_at',
        'last_sms_at',
        'last_sms_status',
        'last_sms_error',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'modem_ready' => 'boolean',
            'signal' => 'integer',
            'balance' => 'decimal:2',
            'balance_checked_at' => 'datetime',
            'last_sms_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * The latest status row for the GSM gateway, or a fresh unsaved model.
     */
    public static function current(): self
    {
        return static::firstOrNew(['device' => self::DEVICE]);
    }
}
