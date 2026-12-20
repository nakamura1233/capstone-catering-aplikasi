<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['catering_delivery_receipts', 'catering_delivery_supplements'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('photo_path')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['catering_delivery_receipts', 'catering_delivery_supplements'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('photo_path'));
        }
    }
};
