<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->string('phone', 13)->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('email')->orWhereNotNull('phone')->exists()) {
            throw new RuntimeException('Rollback dibatalkan: ada akun yang telah menyimpan nomor HP.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
            $table->dropUnique(['phone']);
            $table->dropColumn('phone');
        });
    }
};
