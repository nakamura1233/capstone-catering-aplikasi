<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_order_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catering_order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('publication_id')->constrained('catering_recap_publications')->restrictOnDelete();
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('reference_portions');
            $table->unsignedInteger('reference_version');
            $table->unsignedInteger('carried_portions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_order_dispatches');
    }
};
