<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Student temporary passes no longer ask for a visiting department: the
     * holder is a student, not a visitor. Existing rows keep their value.
     */
    public function up(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->string('visiting_department')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('student_temporary_passes')
            ->whereNull('visiting_department')
            ->update(['visiting_department' => '']);

        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->string('visiting_department')->nullable(false)->change();
        });
    }
};
