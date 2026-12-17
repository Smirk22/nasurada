<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * History of SIM card loads for the GSM module: when the load was made,
     * the amount, and the carrier (Globe, Smart, DITO, etc.).
     */
    public function up(): void
    {
        Schema::create('sim_loads', function (Blueprint $table) {
            $table->id();
            $table->timestamp('loaded_at')->index();
            $table->string('carrier', 50);
            $table->decimal('amount', 10, 2);
            $table->string('description')->nullable();
            $table->string('recorded_by', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sim_loads');
    }
};
