<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_order_dispatches', function (Blueprint $table): void {
            $table->foreignId('courier_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('assigned_at')->nullable();
        });

        Schema::create('catering_delivery_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispatch_id')->unique()->constrained('catering_order_dispatches')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('received_portions');
            $table->dateTime('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_delivery_receipts');

        Schema::table('catering_order_dispatches', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('courier_id');
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropColumn('assigned_at');
        });
    }
};
