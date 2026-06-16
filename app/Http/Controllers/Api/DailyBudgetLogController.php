<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyBudgetLog;
use App\Models\DailyBudgetLogs;
use App\Models\MonthlySetting;
use Illuminate\Http\Request;

class DailyBudgetLogController extends Controller
{
    // ── GET /api/daily-budget-logs ───────────────────────────
    // Ambil log harian user (untuk halaman reminder/monitoring)
    public function index(Request $request)
    {
        $request->validate([
            'monthly_setting_id' => 'required|exists:monthly_settings,id',
        ]);

        // Pastikan monthly_setting milik user
        $monthlySetting = MonthlySetting::where('id', $request->monthly_setting_id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$monthlySetting) {
            return response(['message' => 'Akses ditolak'], 403);
        }

        $logs = DailyBudgetLogs::where('monthly_setting_id', $request->monthly_setting_id)
            ->orderBy('date', 'desc')
            ->get()
            ->map(fn($log) => $this->formatLog($log));

        return response(['data' => $logs], 200);
    }

    // ── GET /api/daily-budget-logs/today ────────────────────
    // Ambil log hari ini saja (untuk notifikasi/reminder)
    public function today(Request $request)
    {
        $request->validate([
            'monthly_setting_id' => 'required|exists:monthly_settings,id',
        ]);

        $monthlySetting = MonthlySetting::where('id', $request->monthly_setting_id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$monthlySetting) {
            return response(['message' => 'Akses ditolak'], 403);
        }

        $log = DailyBudgetLogs::where('monthly_setting_id', $request->monthly_setting_id)
            ->whereDate('date', today())
            ->first();

        if (!$log) {
            return response(['data' => null, 'message' => 'Belum ada transaksi hari ini'], 200);
        }

        return response(['data' => $this->formatLog($log)], 200);
    }

    // ── Helper: format response ──────────────────────────────
    private function formatLog(DailyBudgetLogs $log): array
    {
        return [
            'id'                 => $log->id,
            'monthly_setting_id' => $log->monthly_setting_id,
            'date'               => $log->date->toDateString(),
            'total_pengeluaran'  => $log->total_pengeluaran,
            'daily_budget'       => $log->daily_budget,
            'remaining_daily'    => $log->remaining_daily, // accessor
            'is_over_budget'     => $log->is_over_budget,
        ];
    }
}
