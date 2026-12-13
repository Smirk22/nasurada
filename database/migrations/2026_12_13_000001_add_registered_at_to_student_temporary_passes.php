<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Re-registering the same student reuses their original pass row, so
     * created_at keeps the first registration time. registered_at records
     * the latest registration and is shown in the list.
     */
    public function up(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->timestamp('registered_at')->nullable()->after('reason');
        });

        DB::table('student_temporary_passes')
            ->whereNull('registered_at')
            ->update(['registered_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('student_temporary_passes', function (Blueprint $table) {
            $table->dropColumn('registered_at');
        });
    }
};
