<?php

namespace App\Models;

use App\Models\Concerns\NormalizesPassCredentials;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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

    /**
     * Number of distinct days this student has actually tapped through a
     * student temporary pass. Multiple taps on the same day count once.
     */
    public static function tapDayCount(?string $name): int
    {
        $key = self::normalizeName($name);

        if ($key === '') {
            return 0;
        }

        return (int) EntryLog::query()
            ->where('pass_type', EntryLog::PASS_STUDENT_TEMPORARY)
            ->where('status', 'granted')
            ->where('pass_holder_key', $key)
            ->distinct()
            ->count('date');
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
