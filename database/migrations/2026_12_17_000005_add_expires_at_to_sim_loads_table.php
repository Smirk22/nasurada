<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a SIM load expires (carrier load validity / promo expiry date).
     * Nullable because older/manual records may not know the expiry date.
     */
    public function up(): void
    {
        Schema::table('sim_loads', function (Blueprint $table) {
            $table->date('expires_at')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('sim_loads', function (Blueprint $table) {
            $table->dropColumn('expires_at');
        });
    }
};
