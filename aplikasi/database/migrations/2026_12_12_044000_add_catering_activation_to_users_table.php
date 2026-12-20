<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Akun lama yang sudah diberi peran tetap aktif. Pendaftaran publik
            // secara eksplisit menyimpan status nonaktif sampai diverifikasi Admin.
            $table->boolean('catering_active')->default(true);
            $table->foreignId('catering_enabled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('catering_enabled_at')->nullable();
            $table->index(['catering_role', 'catering_active'], 'users_catering_activation');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('catering_enabled_by');
            $table->dropIndex('users_catering_activation');
            $table->dropColumn(['catering_active', 'catering_enabled_at']);
        });
    }
};
