<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_package_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('receipt_id')->unique()->constrained('catering_delivery_receipts')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('recipient_label', 120);
            $table->string('source_note', 500);
            $table->json('packages');
            $table->dateTime('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_package_acceptances');
    }
};
