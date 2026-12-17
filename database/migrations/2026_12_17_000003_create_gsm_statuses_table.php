<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Latest health report from the GSM modem (A7670C): modem/SIM readiness,
     * signal strength, carrier, SIM balance, and last SMS outcome.
     */
    public function up(): void
    {
        Schema::create('gsm_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('device', 50)->unique();
            $table->boolean('modem_ready')->default(false);
            $table->string('sim_status', 50)->nullable();
            $table->unsignedSmallInteger('signal')->nullable();
            $table->string('carrier', 50)->nullable();
            $table->decimal('balance', 10, 2)->nullable();
            $table->timestamp('balance_checked_at')->nullable();
            $table->timestamp('last_sms_at')->nullable();
            $table->string('last_sms_status', 20)->nullable();
            $table->string('last_sms_error')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gsm_statuses');
    }
};
