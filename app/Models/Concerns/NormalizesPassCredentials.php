<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

trait NormalizesPassCredentials
{
    /**
     * Normalize a pass holder name so casing and extra spacing do not create
     * duplicate registrations.
     */
    public static function normalizeName(?string $name): string
    {
        $cleaned = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', (string) $name) ?? '';

        return Str::lower(trim(preg_replace('/\s+/', ' ', $cleaned) ?? ''));
    }

    public static function normalizeIdNumber(?string $idNumber): string
    {
        return Str::lower(trim((string) $idNumber));
    }
}
