<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_delivery_supplements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->unique()->constrained('catering_delivery_receipts')->restrictOnDelete();
            $table->foreignId('courier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('portions');
            $table->dateTime('assigned_at');
            $table->dateTime('received_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_delivery_supplements');
    }
};
