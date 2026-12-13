<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            // Links a temporary pass to the student record it was issued for.
            // Nullable so passes registered before this change keep working.
            $table->unsignedBigInteger('student_id')->nullable()->index();

            // Audit of the guard's required photo check.
            $table->timestamp('photo_verified_at')->nullable();
            $table->unsignedBigInteger('photo_verified_by')->nullable();
        });
    }

    public function down(): void
    {
        // SQLite refuses to drop a column that still has an index on it.
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->dropIndex(['student_id']);
        });

        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->dropColumn(['student_id', 'photo_verified_at', 'photo_verified_by']);
        });
    }
};
