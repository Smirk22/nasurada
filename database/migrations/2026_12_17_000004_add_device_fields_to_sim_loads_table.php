<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks how a SIM load was recorded: manually in the dashboard, or
     * automatically by the GSM modem from a carrier SMS / balance check.
     * source_ref makes automatic reports idempotent (same SMS read twice).
     */
    public function up(): void
    {
        Schema::table('sim_loads', function (Blueprint $table) {
            $table->string('source', 20)->nullable()->default('manual');
            $table->string('source_ref', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('sim_loads', function (Blueprint $table) {
            $table->dropUnique(['source_ref']);
            $table->dropColumn(['source', 'source_ref']);
        });
    }
};
