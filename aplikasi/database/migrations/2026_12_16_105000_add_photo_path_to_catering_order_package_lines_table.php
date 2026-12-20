<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_order_package_lines', function (Blueprint $table): void {
            $table->string('photo_path', 255)->nullable()->after('unit_price');
        });

        // Salin path foto yang sedang aktif saat migrasi ke baris pesanan lama agar tidak hilang jika katalog diubah.
        $packages = DB::table('catering_daily_packages')->whereNotNull('photo_path')->pluck('photo_path', 'id');
        foreach ($packages as $packageId => $photoPath) {
            DB::table('catering_order_package_lines')
                ->where('package_id', $packageId)
                ->whereNull('photo_path')
                ->update(['photo_path' => $photoPath]);
        }
    }

    public function down(): void
    {
        Schema::table('catering_order_package_lines', function (Blueprint $table): void {
            $table->dropColumn('photo_path');
        });
    }
};
