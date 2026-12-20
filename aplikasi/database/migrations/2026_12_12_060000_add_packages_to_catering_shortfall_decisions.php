<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['catering_delivery_supplements', 'catering_delivery_shortfall_closures'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->json('packages')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['catering_delivery_shortfall_closures', 'catering_delivery_supplements'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('packages');
            });
        }
    }
};
