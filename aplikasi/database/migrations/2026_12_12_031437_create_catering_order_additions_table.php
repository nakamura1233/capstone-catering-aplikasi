<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_order_additions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catering_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('additional_portions');
            $table->unsignedInteger('base_portions');
            $table->unsignedInteger('base_version');
            $table->string('request_reason', 500);
            $table->string('status', 16);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->unsignedInteger('result_portions')->nullable();
            $table->unsignedInteger('result_version')->nullable();
            $table->timestamps();
            $table->index(['catering_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_order_additions');
    }
};
