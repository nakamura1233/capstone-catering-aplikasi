<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_kitchen_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('publication_id')->unique()->constrained('catering_recap_publications')->restrictOnDelete();
            $table->string('status', 16);
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('started_at');
            $table->foreignId('ready_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('ready_at')->nullable();
            $table->string('notes', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_kitchen_progress');
    }
};
