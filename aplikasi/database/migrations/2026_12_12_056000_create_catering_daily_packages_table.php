<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_daily_packages', function (Blueprint $table): void {
            $table->id();
            $table->date('service_date');
            $table->string('meal_session', 10);
            $table->string('name', 100);
            $table->string('contents', 300);
            $table->unsignedInteger('unit_price');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['service_date', 'meal_session', 'name'], 'catering_daily_package_slot_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_daily_packages');
    }
};
