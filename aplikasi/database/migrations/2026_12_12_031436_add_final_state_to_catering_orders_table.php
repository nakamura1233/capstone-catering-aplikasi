<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_orders', function (Blueprint $table): void {
            // Pesanan lama berstatus submitted tidak otomatis menjadi final.
            $table->unsignedInteger('final_version')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catering_orders', function (Blueprint $table): void {
            $table->dropColumn(['final_version', 'finalized_at', 'dispatched_at']);
        });
    }
};
