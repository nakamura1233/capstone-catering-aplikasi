<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_demo_cash_collections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('catering_orders')->restrictOnDelete();
            $table->foreignId('courier_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->dateTime('collected_at');
            $table->foreignId('payment_id')->nullable()->unique()->constrained('catering_demo_payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_demo_cash_collections');
    }
};
