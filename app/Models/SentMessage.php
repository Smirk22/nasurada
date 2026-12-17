<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SentMessage extends Model
{
    use HasFactory;

    protected $table = 'sms_logs';

    public const CHANNEL_GSM = 'gsm';

    public const CHANNEL_API = 'api';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const EVENT_ENTRY = 'entry';

    public const EVENT_EXIT = 'exit';

    public const EVENT_AUTO_TIMEOUT = 'auto_timeout';

    protected $fillable = [
        'student_id',
        'recipient',
        'message',
        'channel',
        'status',
        'event',
        'error',
        'sent_at',
        'dispatched_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'dispatched_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
