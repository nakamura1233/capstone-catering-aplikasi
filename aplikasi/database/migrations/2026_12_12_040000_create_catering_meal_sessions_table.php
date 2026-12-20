<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_meal_sessions', function (Blueprint $table): void {
            $table->date('service_date');
            $table->string('meal_session', 16);
            $table->primary(['service_date', 'meal_session']);
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
        });

        Schema::table('catering_orders', function (Blueprint $table): void {
            $table->index(['service_date', 'meal_session', 'status'], 'catering_orders_session_status');
        });
    }

    public function down(): void
    {
        Schema::table('catering_orders', function (Blueprint $table): void {
            $table->dropIndex('catering_orders_session_status');
        });

        Schema::dropIfExists('catering_meal_sessions');
    }
};
