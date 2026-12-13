<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A physical RFID tag is recycled after a temporary pass ends. The tag
     * used to be unique, which forced the app to rename the previous
     * student's pass row when the tag was given to someone else and erased
     * that student's history. Tags are now only unique while a pass is
     * active (enforced in the controller), so every student keeps their row.
     */
    public function up(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->dropUnique(['rfid_tag']);
        });

        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->index('rfid_tag');
        });
    }

    public function down(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->dropIndex(['rfid_tag']);
        });

        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->unique('rfid_tag');
        });
    }
};
