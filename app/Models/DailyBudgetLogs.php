<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyBudgetLogs extends Model
{
      protected $fillable = [
        'monthly_setting_id',
        'date',
        'total_pengeluaran',
        'daily_budget',
        'is_over_budget',
    ];

    protected $casts = [
        'date'              => 'date',
        'total_pengeluaran' => 'float',
        'daily_budget'      => 'float',
        'is_over_budget'    => 'boolean',
    ];

    // ── Relasi ──────────────────────────────────────────────

    public function monthlySetting()
    {
        return $this->belongsTo(MonthlySetting::class);
    }

    // ── Helper ───────────────────────────────────────────────

    // Sisa budget harian
    public function getRemainingDailyAttribute(): float
    {
        return max(0, $this->daily_budget - $this->total_pengeluaran);
    }
}
