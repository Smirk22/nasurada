<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;

class EntryLog extends Model
{
    use HasFactory;

    public const PASS_STUDENT_TEMPORARY = 'student_temporary_pass';

    public const PASS_VISITOR = 'visitor';

    /**
     * Repeat taps that only need to be shown on the kiosk/live feed are kept
     * here instead of the entry_logs table so they never pollute the logs.
     */
    private const EPHEMERAL_SCANS_CACHE_KEY = 'rfid.ephemeral_scans';

    protected $fillable = [
        'student_id',
        'card_uid',
        'pass_type',
        'pass_holder_name',
        'pass_holder_key',
        'date',
        'time_in',
        'time_out',
        'status',
        'reason',
        'photo_mismatch_flagged',
        'photo_mismatch_reason',
        'photo_mismatch_flagged_at',
    ];

    protected function casts(): array
    {
        return [
            'photo_mismatch_flagged' => 'boolean',
            'photo_mismatch_flagged_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * Temporary pass scans are linked by the scanned tag instead of a
     * visitor_id foreign key. The card_uid is normalized by the scan endpoint.
     * A tag can be recycled, so prefer the active pass and then the newest
     * one when this is only a display fallback.
     *
     * @return HasOne<StudentTemporaryPass, $this>
     */
    public function studentTemporaryPass(): HasOne
    {
        return $this->hasOne(StudentTemporaryPass::class, 'rfid_tag', 'card_uid')
            ->orderByRaw('case when removed_at is null then 0 else 1 end')
            ->orderByDesc('id');
    }

    /** @return HasOne<Visitor, $this> */
    public function visitor(): HasOne
    {
        return $this->hasOne(Visitor::class, 'rfid_tag', 'card_uid');
    }

    /**
     * Which tap day (1-based) this student temporary-pass scan represents.
     * Multiple taps on the same day share the same day number.
     */
    public function tapDayNumber(): ?int
    {
        if ($this->pass_type !== self::PASS_STUDENT_TEMPORARY || ! $this->pass_holder_key) {
            return null;
        }

        $query = self::query()
            ->where('pass_type', self::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->where('pass_holder_key', $this->pass_holder_key)
            ->whereDate('date', '<=', $this->date);

        // After a guard resets a student's tap days, scans in the new cycle
        // count from Day 1 again; older logs keep their historical day number.
        $resetAt = StudentTemporaryPass::latestTapResetForHolderKey($this->pass_holder_key);

        if ($resetAt) {
            if ($this->created_at && $this->created_at->greaterThanOrEqualTo($resetAt)) {
                $query->where('created_at', '>=', $resetAt);
            } else {
                $query->where('created_at', '<=', $resetAt);
            }
        }

        return (int) $query->distinct()->count('date');
    }

    /**
     * Remember a scan that should appear on the kiosk/live feed for today
     * without writing it to the entry_logs table.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function rememberEphemeralScan(array $attributes): void
    {
        $today = $attributes['date'] ?? today()->toDateString();
        $scans = self::ephemeralScans();

        $identity = ! empty($attributes['student_id'])
            ? 'student_'.$attributes['student_id']
            : 'card_'.($attributes['card_uid'] ?? 'unknown');

        $scans[$identity] = array_merge($attributes, [
            'date' => $today,
            'updated_at_ts' => now()->timestamp,
        ]);

        Cache::put(self::EPHEMERAL_SCANS_CACHE_KEY, $scans, now()->endOfDay());
    }

    /**
     * Ephemeral scans recorded today, keyed by their owner identity.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function ephemeralScans(): array
    {
        $scans = Cache::get(self::EPHEMERAL_SCANS_CACHE_KEY, []);
        $today = today()->toDateString();

        return array_filter(
            is_array($scans) ? $scans : [],
            fn ($scan) => is_array($scan) && ($scan['date'] ?? null) === $today
        );
    }

    /**
     * Build an unsaved EntryLog instance for an ephemeral scan so the kiosk,
     * live feed, and their shared rendering can treat it like a normal log.
     *
     * @param  array<string, mixed>  $scan
     */
    public static function fromEphemeralScan(array $scan): self
    {
        $log = new self([
            'student_id' => $scan['student_id'] ?? null,
            'card_uid' => $scan['card_uid'] ?? null,
            'pass_type' => $scan['pass_type'] ?? null,
            'date' => $scan['date'] ?? today()->toDateString(),
            'time_in' => $scan['time_in'] ?? null,
            'time_out' => $scan['time_out'] ?? null,
            'status' => $scan['status'] ?? 'denied',
            'reason' => $scan['reason'] ?? null,
        ]);

        $log->exists = false;
        $log->updated_at = Carbon::createFromTimestamp(
            $scan['updated_at_ts'] ?? now()->timestamp,
            config('app.timezone')
        );
        $log->created_at = $log->updated_at;
        $log->setAttribute('ephemeral_updated_at_ts', $log->updated_at->timestamp);

        if (! empty($scan['student_id'])) {
            $log->setRelation('student', Student::find($scan['student_id']));
        }

        return $log;
    }
}
