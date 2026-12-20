<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_recap_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('publication_id')->unique()->constrained('catering_recap_publications')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('used_at');
            $table->dateTime('recorded_at');
            $table->string('confirmation', 500);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_recap_uses');
    }
};
