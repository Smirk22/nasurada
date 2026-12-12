<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The maintenance mode feature was removed from the Super Admin
        // settings, so drop the now-unused setting if it exists.
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'maintenance_mode')->delete();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'maintenance_mode'],
                ['value' => '0', 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }
};
