<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_package_acceptances', function (Blueprint $table): void {
            $table->string('evidence_method', 24)->default('recipient_reference');
        });
    }

    public function down(): void
    {
        Schema::table('catering_package_acceptances', fn (Blueprint $table) => $table->dropColumn('evidence_method'));
    }
};
