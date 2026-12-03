<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EntryLog extends Model
{
    use HasFactory;

    public const PASS_STUDENT_TEMPORARY = 'student_temporary_pass';

    public const PASS_VISITOR = 'visitor';

    protected $fillable = [
        'student_id',
        'card_uid',
        'pass_type',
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
     *
     * @return HasOne<StudentTemporaryPass, $this>
     */
    public function studentTemporaryPass(): HasOne
    {
        return $this->hasOne(StudentTemporaryPass::class, 'rfid_tag', 'card_uid');
    }

    /** @return HasOne<Visitor, $this> */
    public function visitor(): HasOne
    {
        return $this->hasOne(Visitor::class, 'rfid_tag', 'card_uid');
    }
}
