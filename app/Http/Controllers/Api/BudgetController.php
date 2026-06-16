<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Category;
use App\Models\MonthlySetting;
use Illuminate\Http\Request;

class BudgetController extends Controller
{
    // ── GET /api/budgets ─────────────────────────────────────
    // Ambil semua budget milik user untuk bulan tertentu
    public function index(Request $request)
    {
        $query = Budget::with(['category', 'monthlySetting'])
            ->whereHas('monthlySetting', function ($q) use ($request) {
                $q->where('user_id', $request->user()->id);
            })
            ->whereHas('category', function ($q) use ($request) {
                $q->where('user_id', $request->user()->id);
            });

        // Filter opsional by monthly_setting_id
        if ($request->filled('monthly_setting_id')) {
            $query->where('monthly_setting_id', $request->monthly_setting_id);
        }

        $data = $query->get()->map(fn($b) => $this->formatBudget($b));

        return response(['data' => $data], 200);
    }

    // ── POST /api/budgets ────────────────────────────────────
    // Buat budget baru untuk kategori
    public function store(Request $request)
    {
        $request->validate([
            'monthly_setting_id'  => 'required|exists:monthly_settings,id',
            'category_id'         => 'required|exists:categories,id',
            'budget_amount'       => 'required|numeric|min:0',
            'daily_budget_amount' => 'required|numeric|min:0',
        ]);

        $userId = $request->user()->id;

        // Pastikan monthly_setting milik user
        $monthlySetting = MonthlySetting::where('id', $request->monthly_setting_id)
            ->where('user_id', $userId)
            ->first();

        if (!$monthlySetting) {
            return response(['message' => 'Akses ditolak'], 403);
        }

        // Pastikan category milik user
        $category = Category::where('id', $request->category_id)
            ->where('user_id', $userId)
            ->first();

        if (!$category) {
            return response(['message' => 'Kategori tidak ditemukan atau bukan milik Anda'], 403);
        }

        // Cek duplikat
        $exists = Budget::where('monthly_setting_id', $request->monthly_setting_id)
            ->where('category_id', $request->category_id)
            ->exists();

        if ($exists) {
            return response(['message' => 'Budget untuk kategori ini sudah ada'], 400);
        }

        $budget = Budget::create([
            'monthly_setting_id'  => $request->monthly_setting_id,
            'category_id'         => $request->category_id,
            'budget_amount'       => $request->budget_amount,
            'daily_budget_amount' => $request->daily_budget_amount,
            'spent_amount'        => 0,
        ]);

        $budget->load(['category', 'monthlySetting']);

        return response([
            'message' => 'Budget berhasil dibuat',
            'data'    => $this->formatBudget($budget),
        ], 201);
    }

    // ── GET /api/budgets/{id} ────────────────────────────────
    public function show(Request $request, $id)
    {
        $budget = Budget::with(['category', 'monthlySetting'])
            ->whereHas('monthlySetting', function ($q) use ($request) {
                $q->where('user_id', $request->user()->id);
            })
            ->where('id', $id)
            ->first();

        if (!$budget) {
            return response(['message' => 'Data tidak ditemukan'], 404);
        }

        return response(['data' => $this->formatBudget($budget)], 200);
    }

    // ── PUT /api/budgets/{id} ────────────────────────────────
    // Update nominal budget (bulanan & harian)
    public function update(Request $request, $id)
    {
        $budget = Budget::whereHas('monthlySetting', function ($q) use ($request) {
            $q->where('user_id', $request->user()->id);
        })
            ->where('id', $id)
            ->first();

        if (!$budget) {
            return response(['message' => 'Data tidak ditemukan'], 404);
        }

        $request->validate([
            'budget_amount'       => 'sometimes|numeric|min:0',
            'daily_budget_amount' => 'sometimes|numeric|min:0',
            'spent_amount'        => 'sometimes|numeric|min:0',
        ]);

        // ← hapus array_filter, pakai manual biar nilai 0 tetap tersimpan
        $updateData = [];

        if ($request->has('budget_amount')) {
            $updateData['budget_amount'] = $request->budget_amount;
        }

        if ($request->has('daily_budget_amount')) {
            $updateData['daily_budget_amount'] = $request->daily_budget_amount;
        }

        if ($request->has('spent_amount')) {
            $updateData['spent_amount'] = $request->spent_amount; // ← 0 tetap tersimpan
        }

        $budget->update($updateData);

        return response([
            'message' => 'Budget berhasil diupdate',
            'data'    => $this->formatBudget($budget->fresh(['category', 'monthlySetting'])),
        ], 200);
    }
    // ── DELETE /api/budgets/{id} ─────────────────────────────
    public function destroy(Request $request, $id)
    {
        $budget = Budget::whereHas('monthlySetting', function ($q) use ($request) {
            $q->where('user_id', $request->user()->id);
        })
            ->where('id', $id)
            ->first();

        if (!$budget) {
            return response(['message' => 'Data tidak ditemukan'], 404);
        }

        $budget->delete();

        return response(['message' => 'Budget berhasil dihapus'], 200);
    }

    // ── Helper: format response ──────────────────────────────
    private function formatBudget(Budget $budget): array
    {
        return [
            'id'                  => $budget->id,
            'monthly_setting_id'  => $budget->monthly_setting_id,
            'category_id'         => $budget->category_id,
            'category'            => $budget->category,
            'monthly_setting'     => $budget->monthlySetting,
            'budget_amount'       => $budget->budget_amount,
            'daily_budget_amount' => $budget->daily_budget_amount,
            'spent_amount'        => $budget->spent_amount,
            'remaining_amount'    => $budget->remaining_amount,   // accessor
            'usage_percent'       => $budget->usage_percent,      // accessor
            'is_exceeded'         => $budget->is_exceeded,        // accessor
            'created_at'          => $budget->created_at,
            'updated_at'          => $budget->updated_at,
        ];
    }
}
