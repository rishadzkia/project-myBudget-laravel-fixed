<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\DailyBudgetLogs;

class BudgetService
{
    /**
     * Dipanggil setelah transaksi pengeluaran berhasil disimpan.
     * Menambah spent_amount pada budget kategori terkait,
     * lalu update atau buat daily_budget_log untuk reminder harian.
     *
     * @param int   $monthlySettingId
     * @param int   $categoryId
     * @param float $amount  — nominal transaksi
     */
    public function processExpense(
        int $monthlySettingId,
        int $categoryId,
        float $amount
    ): void {
        // 1. Cari budget untuk kategori ini di bulan ini
        $budget = Budget::where('monthly_setting_id', $monthlySettingId)
            ->where('category_id', $categoryId)
            ->first();

        if (!$budget) {
            // Kategori ini tidak punya budget — skip, tidak apa-apa
            return;
        }

        // 2. Tambah spent_amount
        $budget->increment('spent_amount', $amount);

        // 3. Update daily budget log untuk reminder harian
        $this->updateDailyLog($monthlySettingId, $budget->daily_budget_amount, $amount);
    }

    /**
     * Dipanggil saat transaksi dihapus atau diedit (rollback).
     * Mengurangi spent_amount agar tidak minus.
     */
    public function reverseExpense(
        int $monthlySettingId,
        int $categoryId,
        float $amount
    ): void {
        $budget = Budget::where('monthly_setting_id', $monthlySettingId)
            ->where('category_id', $categoryId)
            ->first();

        if (!$budget) return;

        // Pastikan tidak minus
        $newSpent = max(0, $budget->spent_amount - $amount);
        $budget->update(['spent_amount' => $newSpent]);

        // Kurangi juga dari daily log hari ini
        $this->reverseDailyLog($monthlySettingId, $amount);
    }

    // ── Private helpers ──────────────────────────────────────

    private function updateDailyLog(
        int $monthlySettingId,
        float $dailyBudgetAmount,
        float $amount
    ): void {
        $log = DailyBudgetLogs::firstOrCreate(
            [
                'monthly_setting_id' => $monthlySettingId,
                'date'               => today(),
            ],
            [
                'total_pengeluaran' => 0,
                // Ambil daily_budget_amount dari budget saat log pertama dibuat
                'daily_budget'      => $dailyBudgetAmount,
                'is_over_budget'    => false,
            ]
        );

        $log->increment('total_pengeluaran', $amount);
        $log->refresh();

        // Update status over budget
        $log->update([
            'is_over_budget' => $log->total_pengeluaran > $log->daily_budget,
        ]);
    }

    private function reverseDailyLog(int $monthlySettingId, float $amount): void
    {
        $log = DailyBudgetLogs::where('monthly_setting_id', $monthlySettingId)
            ->whereDate('date', today())
            ->first();

        if (!$log) return;

        $newTotal = max(0, $log->total_pengeluaran - $amount);
        $log->update([
            'total_pengeluaran' => $newTotal,
            'is_over_budget'    => $newTotal > $log->daily_budget,
        ]);
    }
}
