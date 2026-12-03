<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entry_logs', function (Blueprint $table) {
            $table->boolean('photo_mismatch_flagged')->default(false)->after('reason');
            $table->text('photo_mismatch_reason')->nullable()->after('photo_mismatch_flagged');
            $table->timestamp('photo_mismatch_flagged_at')->nullable()->after('photo_mismatch_reason');
        });
    }

    public function down(): void
    {
        Schema::table('entry_logs', function (Blueprint $table) {
            $table->dropColumn(['photo_mismatch_flagged', 'photo_mismatch_reason', 'photo_mismatch_flagged_at']);
        });
    }
};
