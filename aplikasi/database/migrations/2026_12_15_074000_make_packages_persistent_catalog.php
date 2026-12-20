<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catering_daily_packages', function (Blueprint $table): void {
            $table->dropUnique('catering_daily_package_slot_name_unique');
        });

        Schema::table('catering_daily_packages', function (Blueprint $table): void {
            $table->date('service_date')->nullable()->change();
        });

        // Migrasikan paket lama menjadi katalog menu tetap (berlaku Siang & Sore setiap hari) tanpa kehilangan data/foto.
        $seenNames = [];
        foreach (DB::table('catering_daily_packages')->orderBy('id')->get(['id', 'name', 'service_date', 'meal_session']) as $row) {
            $key = mb_strtolower($row->name);
            $newName = $row->name;
            if (isset($seenNames[$key])) {
                $suffix = ' ('.$row->id.')';
                $newName = mb_substr($row->name, 0, 100 - strlen($suffix)).$suffix;
            }
            $seenNames[mb_strtolower($newName)] = true;
            DB::table('catering_daily_packages')->where('id', $row->id)->update([
                'service_date' => null,
                'meal_session' => 'semua',
                'name' => $newName,
            ]);
        }

        Schema::table('catering_daily_packages', function (Blueprint $table): void {
            $table->unique('name', 'catering_daily_package_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('catering_daily_packages', function (Blueprint $table): void {
            $table->dropUnique('catering_daily_package_name_unique');
        });

        DB::table('catering_daily_packages')->whereNull('service_date')->update(['service_date' => now('Asia/Jakarta')->toDateString()]);
        DB::table('catering_daily_packages')->where('meal_session', 'semua')->update(['meal_session' => 'siang']);

        Schema::table('catering_daily_packages', function (Blueprint $table): void {
            $table->date('service_date')->nullable(false)->change();
            $table->unique(['service_date', 'meal_session', 'name'], 'catering_daily_package_slot_name_unique');
        });
    }
};
