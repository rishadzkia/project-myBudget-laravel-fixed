<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    use HasFactory;
    protected $fillable = [
    'monthly_setting_id',
    'category_id',
    'budget_amount',
    'daily_budget_amount',
    'spent_amount',
    'reset_at',
];

protected $casts = [
    'budget_amount' => 'double',
    'daily_budget_amount' => 'double',
    'spent_amount' => 'double',
    'reset_at' => 'datetime',
];

    // ── Relasi ──────────────────────────────────────────────

    public function monthlySetting()
    {
        return $this->belongsTo(MonthlySetting::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    // ── Accessor / Helper ────────────────────────────────────

    // Sisa budget bulanan
    public function getRemainingAmountAttribute(): float
    {
        return max(0, $this->budget_amount - $this->spent_amount);
    }

    // Persentase pemakaian (0–100)
    public function getUsagePercentAttribute(): float
    {
        if ($this->budget_amount <= 0) return 0;
        return min(100, ($this->spent_amount / $this->budget_amount) * 100);
    }

    // Cek budget bulanan sudah habis
    public function getIsExceededAttribute(): bool
    {
        return $this->spent_amount >= $this->budget_amount;
    }
}
