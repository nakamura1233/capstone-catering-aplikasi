<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_demo_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('catering_orders')->restrictOnDelete();
            $table->foreignId('acceptance_id')->unique()->constrained('catering_package_acceptances')->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->json('lines');
            $table->unsignedBigInteger('total');
            $table->dateTime('issued_at');
        });

        Schema::create('catering_demo_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('catering_demo_invoices')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('reference', 80)->unique();
            $table->string('method', 12);
            $table->unsignedBigInteger('amount');
            $table->dateTime('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_demo_payments');
        Schema::dropIfExists('catering_demo_invoices');
    }
};
