<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guard so databases that were already renamed manually are untouched.
        if (Schema::hasTable('sent_messages') && ! Schema::hasTable('sms_logs')) {
            Schema::rename('sent_messages', 'sms_logs');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sms_logs') && ! Schema::hasTable('sent_messages')) {
            Schema::rename('sms_logs', 'sent_messages');
        }
    }
};
