<?php

namespace App\Support;

use App\Models\Setting;

class StudentSectionCatalog
{
    public const SETTINGS_KEY = 'student_sections_by_year_semester';

    private const LEGACY_SETTINGS_KEY = 'student_sections_by_year';

    /**
     * @var array<int, array<string, array<int, string>>>
     */
    public const DEFAULTS = [
        1 => ['1st Semester' => ['S1A1', 'S1B1', 'S1C1'], '2nd Semester' => ['S2A2', 'S2B2', 'S2C2']],
        2 => ['1st Semester' => ['S3B1', 'S3C1'], '2nd Semester' => ['S4B2', 'S4C2']],
        3 => ['1st Semester' => ['S5B2', 'S5C2'], '2nd Semester' => ['S6B3', 'S6C3']],
        4 => ['1st Semester' => ['S7C3', 'S7C4'], '2nd Semester' => ['S8C3', 'S8C4']],
    ];

    /**
     * @return array<int, array<string, array<int, string>>>
     */
    public static function byYearSemester(): array
    {
        $stored = Setting::value(self::SETTINGS_KEY);
        $decoded = is_string($stored) && $stored !== '' ? json_decode($stored, true) : null;

        // Migrate legacy year-only structure (year => [sections]) into year+semester structure.
        if (! is_array($decoded)) {
            $legacy = Setting::value(self::LEGACY_SETTINGS_KEY);
            $legacyDecoded = is_string($legacy) && $legacy !== '' ? json_decode($legacy, true) : null;
            if (is_array($legacyDecoded)) {
                $decoded = [];
                foreach (self::DEFAULTS as $year => $defaultsBySem) {
                    $custom = $legacyDecoded[$year] ?? $legacyDecoded[(string) $year] ?? [];
                    $custom = is_array($custom) ? array_values(array_filter($custom, 'is_string')) : [];
                    $decoded[$year] = [];
                    foreach ($defaultsBySem as $sem => $defaults) {
                        $decoded[$year][$sem] = array_values(array_unique(array_merge($defaults, $custom)));
                    }
                }
            }
        }

        $sections = self::DEFAULTS;

        if (is_array($decoded)) {
            foreach (self::DEFAULTS as $year => $defaultsBySem) {
                $yearData = $decoded[$year] ?? $decoded[(string) $year] ?? null;
                $sections[$year] = [];

                foreach ($defaultsBySem as $sem => $defaults) {
                    $custom = [];
                    if (is_array($yearData)) {
                        $candidate = $yearData[$sem] ?? null;
                        if (is_array($candidate)) {
                            $custom = $candidate;
                        } elseif (array_is_list($yearData)) {
                            $custom = $yearData;
                        }
                    }

                    $custom = array_values(array_filter($custom, 'is_string'));
                    $merged = array_merge($defaults, $custom);
                    $merged = array_values(array_unique(array_map(static fn ($value) => strtoupper(trim($value)), $merged)));
                    $merged = array_values(array_filter($merged, static fn ($value) => $value !== '' && preg_match('/^[A-Z0-9-]+$/', $value)));
                    $sections[$year][$sem] = $merged;
                }
            }
        }

        return $sections;
    }
}
