<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_number',
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'course',
        'year_level',
        'semester',
        'section',
        'phone_number',
        'rfid_tag',
        'archived_rfid_tag',
        'photo',
        'photo_hash',
        'status',
        'archived_at',
        'school_year',
        'enrollment_confirmed',
        'card_type',
        'valid_until',
    ];

    protected function casts(): array
    {
        return [
            'enrollment_confirmed' => 'boolean',
            'valid_until' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived($query)
    {
        return $query->whereNotNull('archived_at');
    }

    // Helper attribute to get full name easily
    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
            $this->suffix,
        ])));
    }

    public static function currentSchoolYear(): string
    {
        $configured = config('app.school_year');

        if ($configured) {
            return $configured;
        }

        $start = now()->month >= 6 ? now()->year : now()->year - 1;

        return $start.'-'.($start + 1);
    }
}
