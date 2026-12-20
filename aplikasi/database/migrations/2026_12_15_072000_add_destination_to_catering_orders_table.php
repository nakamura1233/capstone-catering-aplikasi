<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_orders', function (Blueprint $table): void {
            $table->string('delivery_address', 250)->nullable();
            $table->string('delivery_map_url', 2048)->nullable();
            $table->string('delivery_phone', 13)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catering_orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_address', 'delivery_map_url', 'delivery_phone']);
        });
    }
};
