<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catering_recap_publications', function (Blueprint $table): void {
            $table->id();
            $table->date('service_date');
            $table->string('meal_session', 16);
            $table->unsignedInteger('version');
            $table->unsignedBigInteger('total_portions');
            $table->json('snapshot');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at');
            $table->unique(['service_date', 'meal_session', 'version'], 'recap_publication_per_session');
            $table->foreign(['service_date', 'meal_session'], 'recap_publication_session_fk')
                ->references(['service_date', 'meal_session'])->on('catering_meal_sessions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_recap_publications');
    }
};
