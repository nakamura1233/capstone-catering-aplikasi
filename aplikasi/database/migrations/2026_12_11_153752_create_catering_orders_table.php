<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mandor_id')->constrained('users')->restrictOnDelete();
            $table->date('service_date');
            $table->string('meal_session', 16);
            $table->unsignedInteger('portions');
            $table->string('status', 24)->default('submitted');
            $table->timestamps();

            // Validasi HTTP saja tidak cukup jika dua kiriman masuk bersamaan.
            $table->unique(['mandor_id', 'service_date', 'meal_session'], 'catering_order_per_session');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_orders');
    }
};
