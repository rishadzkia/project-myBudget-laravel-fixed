<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
         Schema::create('daily_budget_logs', function (Blueprint $table) {
             $table->id();

            // Cukup monthly_setting_id saja, tidak perlu user_id karena
            // monthly_setting sudah belongsTo user
            $table->foreignId('monthly_setting_id')
                ->constrained('monthly_settings')
                ->cascadeOnDelete();

            $table->date('date');

            // Total pengeluaran semua kategori pada hari ini
            $table->decimal('total_pengeluaran', 15, 2)->default(0);

            // Batas harian yang diambil dari budget.daily_budget_amount
            // disimpan di sini agar log tetap akurat meski budget diubah
            $table->decimal('daily_budget', 15, 2)->default(0);

            // true jika total_pengeluaran melebihi daily_budget
            $table->boolean('is_over_budget')->default(false);

            $table->unique(['monthly_setting_id', 'date']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_budget_logs');
    }
};
