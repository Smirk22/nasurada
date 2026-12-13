<?php

namespace App\Models;

use App\Models\Concerns\NormalizesPassCredentials;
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
        'rfid_tag',
        'removed_at',
        'photo_verified_at',
        'photo_verified_by',
    ];

    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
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

        return (int) EntryLog::query()
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->whereIn('pass_holder_key', $keys)
            ->distinct()
            ->count('date');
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
