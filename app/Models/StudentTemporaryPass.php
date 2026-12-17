<?php

namespace App\Models;

use App\Models\Concerns\NormalizesPassCredentials;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class StudentTemporaryPass extends Model
{
    use HasFactory;
    use NormalizesPassCredentials;

    /**
     * A student may use a student temporary pass for at most this many
     * distinct tap days.
     */
    public const MAX_TAP_DAYS = 3;

    protected $fillable = [
        'student_id',
        'student_name',
        'id_type',
        'id_number',
        'visiting_department',
        'reason',
        'registered_at',
        'tap_reset_at',
        'rfid_tag',
        'removed_at',
        'photo_verified_at',
        'photo_verified_by',
    ];

    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'tap_reset_at' => 'datetime',
            'removed_at' => 'datetime',
            'photo_verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return HasMany<EntryLog, $this> */
    public function entryLogs(): HasMany
    {
        return $this->hasMany(EntryLog::class, 'card_uid', 'rfid_tag');
    }

    /**
     * Stable key used by entry logs to count tap days for this pass. Newer
     * passes use the student record, while legacy rows fall back to the name.
     */
    public function holderKey(): string
    {
        return $this->student_id
            ? 'student:'.$this->student_id
            : self::normalizeName($this->student_name);
    }

    public function isActive(): bool
    {
        return is_null($this->removed_at);
    }

    public function scopeActive($query)
    {
        return $query->whereNull('removed_at');
    }

    /**
     * Number of distinct days this student has actually tapped through a
     * student temporary pass. Multiple taps on the same day count once.
     */
    public static function tapDayCount(?string $name): int
    {
        return self::tapDayCountForNames([$name]);
    }

    /**
     * Number of distinct days any of these names has actually tapped through a
     * student temporary pass. Used when an existing pass is reused under a
     * different spelling or ID number, so the old tap days still count.
     *
     * @param  iterable<int, string|null>  $names
     */
    public static function tapDayCountForNames(iterable $names): int
    {
        return self::tapDayCountForStudent(null, $names);
    }

    /**
     * Distinct tap days for a linked student record. Legacy name-based logs
     * are included so tap history survives the switch to student records.
     *
     * @param  iterable<int, string|null>  $names
     */
    public static function tapDayCountForStudent(?int $studentId, iterable $names = []): int
    {
        $keys = collect($names)
            ->map(fn ($name) => self::normalizeName($name))
            ->filter()
            ->when($studentId, fn ($keys) => $keys->push('student:'.$studentId))
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            return 0;
        }

        $resetAt = self::latestTapResetAt($studentId, $names);

        return (int) EntryLog::query()
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->whereIn('pass_holder_key', $keys)
            ->when($resetAt, fn ($query) => $query->where('created_at', '>=', $resetAt))
            ->distinct()
            ->count('date');
    }

    /**
     * Latest tap-day reset recorded for a student (matching the student record
     * or one of the legacy pass holder names).
     *
     * @param  iterable<int, string|null>  $names
     */
    public static function latestTapResetAt(?int $studentId, iterable $names = []): ?CarbonInterface
    {
        $nameKeys = collect($names)
            ->map(fn ($name) => self::normalizeName($name))
            ->filter()
            ->unique();

        $latest = self::query()
            ->whereNotNull('tap_reset_at')
            ->get(['student_id', 'student_name', 'tap_reset_at'])
            ->filter(function (StudentTemporaryPass $pass) use ($studentId, $nameKeys) {
                if ($studentId && (int) $pass->student_id === (int) $studentId) {
                    return true;
                }

                return $nameKeys->contains(self::normalizeName($pass->student_name));
            })
            ->max(fn (StudentTemporaryPass $pass) => $pass->tap_reset_at?->getTimestamp());

        return $latest ? \Illuminate\Support\Carbon::createFromTimestamp((int) $latest) : null;
    }

    /**
     * Latest tap-day reset recorded for an entry log holder key
     * ("student:ID" for new passes, normalized name for legacy passes).
     */
    public static function latestTapResetForHolderKey(?string $holderKey): ?CarbonInterface
    {
        if ($holderKey === null || $holderKey === '') {
            return null;
        }

        $latest = self::query()
            ->whereNotNull('tap_reset_at')
            ->get(['id', 'student_id', 'student_name', 'tap_reset_at'])
            ->filter(function (StudentTemporaryPass $pass) use ($holderKey) {
                return $pass->holderKey() === $holderKey
                    || self::normalizeName($pass->student_name) === $holderKey;
            })
            ->max(fn (StudentTemporaryPass $pass) => $pass->tap_reset_at?->getTimestamp());

        return $latest ? \Illuminate\Support\Carbon::createFromTimestamp((int) $latest) : null;
    }

    /**
     * True when this student already completed a temporary pass today:
     * a granted scan with both a time in and a time out on today's date.
     * Such a student must not be registered again until the next day.
     *
     * @param  iterable<int, string|null>  $names
     */
    public static function completedPassToday(?int $studentId, iterable $names = []): bool
    {
        $keys = collect($names)
            ->map(fn ($name) => self::normalizeName($name))
            ->filter()
            ->when($studentId, fn ($keys) => $keys->push('student:'.$studentId))
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            return false;
        }

        return EntryLog::query()
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->whereIn('pass_holder_key', $keys)
            ->whereDate('date', today())
            ->whereNotNull('time_in')
            ->whereNotNull('time_out')
            ->exists();
    }

    /**
     * Holder keys (student:ID or normalized legacy name) of temporary passes
     * whose holder name, ID, tag, or linked student record matches the term.
     * Entry log searches use these keys instead of joining by RFID tag,
     * because tags are recycled between students.
     *
     * @param  callable|null  $constraint  Optional extra query constraint on the pass query.
     * @return array<int, string>
     */
    public static function holderKeysMatching(?string $term = null, ?callable $constraint = null): array
    {
        $query = self::query();

        if ($constraint) {
            $constraint($query);
        }

        if ($term !== null && $term !== '') {
            $query->where(function ($query) use ($term) {
                $query->where('student_name', 'like', '%'.$term.'%')
                    ->orWhere('id_number', 'like', '%'.$term.'%')
                    ->orWhere('rfid_tag', 'like', '%'.$term.'%')
                    ->orWhereHas('student', function ($studentQuery) use ($term) {
                        $studentQuery->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('middle_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('suffix', 'like', '%'.$term.'%')
                            ->orWhere('student_number', 'like', '%'.$term.'%');
                    });
            });
        }

        return $query
            ->get()
            ->map(fn (StudentTemporaryPass $pass) => $pass->holderKey())
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Tap days used by this pass, counting the linked student record and the
     * pass holder name for older logs.
     */
    public function tapDaysUsed(): int
    {
        return self::tapDayCountForStudent($this->student_id, [$this->student_name]);
    }

    /**
     * Tap-day counts keyed by normalized student name, for the given names.
     *
     * @param  iterable<int, string|null>  $names
     * @return array<string, int>
     */
    public static function tapDayCounts(iterable $names): array
    {
        $keys = collect($names)
            ->map(fn ($name) => self::normalizeName($name))
            ->filter()
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            return [];
        }

        $counts = EntryLog::query()
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->whereIn('pass_holder_key', $keys)
            ->selectRaw('pass_holder_key, COUNT(DISTINCT date) as tap_days')
            ->groupBy('pass_holder_key')
            ->pluck('tap_days', 'pass_holder_key');

        return $keys
            ->mapWithKeys(fn (string $key) => [$key => (int) ($counts[$key] ?? 0)])
            ->all();
    }

    /**
     * Distinct dates this student has tapped, oldest first.
     *
     * @return Collection<int, string>
     */
    public static function tapDates(?string $name): Collection
    {
        $key = self::normalizeName($name);

        if ($key === '') {
            return collect();
        }

        return EntryLog::query()
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->where('pass_holder_key', $key)
            ->distinct()
            ->orderBy('date')
            ->pluck('date');
    }

    public static function hasReachedTapLimit(?string $name): bool
    {
        return self::tapDayCount($name) >= self::MAX_TAP_DAYS;
    }
}
