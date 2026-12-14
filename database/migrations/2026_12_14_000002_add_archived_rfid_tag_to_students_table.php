<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('archived_rfid_tag')->nullable()->after('rfid_tag')->index();
        });

        // Keep the tag of any student archived before this column existed so
        // the gate can identify it as an archived student instead of unknown.
        DB::table('students')
            ->whereNotNull('archived_at')
            ->whereNotNull('rfid_tag')
            ->where('rfid_tag', '<>', '')
            ->update([
                'archived_rfid_tag' => DB::raw('rfid_tag'),
                'rfid_tag' => null,
            ]);
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['archived_rfid_tag']);
            $table->dropColumn('archived_rfid_tag');
        });
    }
};
