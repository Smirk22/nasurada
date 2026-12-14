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
            $table->string('photo_hash', 64)->nullable()->after('photo')->index();
        });

        // Backfill hashes for photos uploaded before duplicate detection existed.
        DB::table('students')
            ->whereNotNull('photo')
            ->where('photo', '<>', '')
            ->orderBy('id')
            ->chunkById(100, function ($students) {
                foreach ($students as $student) {
                    $path = storage_path('app/public/'.ltrim((string) $student->photo, '/'));

                    if (! is_file($path)) {
                        continue;
                    }

                    $hash = hash_file('sha256', $path);

                    if ($hash !== false) {
                        DB::table('students')
                            ->where('id', $student->id)
                            ->update(['photo_hash' => $hash]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['photo_hash']);
            $table->dropColumn('photo_hash');
        });
    }
};
