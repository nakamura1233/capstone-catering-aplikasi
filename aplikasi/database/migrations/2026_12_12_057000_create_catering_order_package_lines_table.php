<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_order_package_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('catering_orders')->restrictOnDelete();
            $table->foreignId('package_id')->constrained('catering_daily_packages')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('contents', 300);
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('portions');
            $table->unique(['order_id', 'package_id'], 'catering_order_package_line_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_order_package_lines');
    }
};
