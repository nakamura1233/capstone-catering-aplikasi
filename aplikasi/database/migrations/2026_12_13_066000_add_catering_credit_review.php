<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('catering_order_held')->default(false));
        Schema::table('catering_demo_invoices', fn (Blueprint $table) => $table->date('due_on')->nullable());
        Schema::create('catering_credit_policies', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('review_months');
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('updated_at');
        });
        Schema::create('catering_order_permission_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mandor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('action', 12);
            $table->string('reason', 300);
            $table->dateTime('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catering_order_permission_events');
        Schema::dropIfExists('catering_credit_policies');
        Schema::table('catering_demo_invoices', fn (Blueprint $table) => $table->dropColumn('due_on'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('catering_order_held'));
    }
};
