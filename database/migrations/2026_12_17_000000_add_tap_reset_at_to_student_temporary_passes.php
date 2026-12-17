<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a guard resets a student's temporary pass tap days, tap_reset_at
     * records the cutoff: entry logs before this moment no longer count
     * toward the 3-day limit, so the student can scan up to 3 days again.
     * The old logs stay in the entry log history.
     */
    public function up(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->timestamp('tap_reset_at')->nullable()->after('registered_at');
        });
    }

    public function down(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->dropColumn('tap_reset_at');
        });
    }
};
