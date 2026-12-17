<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * GSM SMS delivery tracking: channel (gsm/api), delivery status,
     * entry/exit event, delivery error, and when the message was handed to the
     * Arduino modem. Existing rows came from the old UniSMS API and were sent.
     */
    public function up(): void
    {
        Schema::table('sms_logs', function (Blueprint $table) {
            $table->string('channel', 20)->nullable();
            $table->string('status', 20)->nullable();
            $table->string('event', 20)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('dispatched_at')->nullable();
        });

        DB::table('sms_logs')
            ->whereNull('channel')
            ->update([
                'channel' => 'api',
                'status' => 'sent',
            ]);
    }

    public function down(): void
    {
        Schema::table('sms_logs', function (Blueprint $table) {
            $table->dropColumn(['channel', 'status', 'event', 'error', 'dispatched_at']);
        });
    }
};
