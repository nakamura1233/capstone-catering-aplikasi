<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_delivery_receipts', function (Blueprint $table): void {
            $table->string('discrepancy_note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catering_delivery_receipts', function (Blueprint $table): void {
            $table->dropColumn('discrepancy_note');
        });
    }
};
