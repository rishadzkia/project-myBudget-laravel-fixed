<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction as ModelsRecurringTransaction;
use App\Services\RecurringTransactionService;
use Illuminate\Http\Request;

class RecurringTransactionController extends Controller
{
    public function __construct(private RecurringTransactionService $service) {}

    // 🔍 GET semua transaksi rutin milik user
    public function index(Request $request)
    {
        $data = \App\Models\RecurringTransaction::with(['account', 'category'])
            ->where('user_id', $request->user()->id)
            ->get();

        return response([
            'data' => $data
        ], 200);
    }

    // ➕ CREATE
    public function store(Request $request)
    {
        $request->validate([
            'account_id' => 'required|exists:accounts,id',
            'category_id' => 'nullable|exists:categories,id',
            'type' => 'required|in:pemasukan,pengeluaran',
            'amount' => 'required|numeric|min:0',
            'day' => 'required|integer|min:1|max:31',
            'note' => 'nullable|string|max:255',
        ]);

        $userId = $request->user()->id;

        $account = Account::where('id', $request->account_id)
            ->where('user_id', $userId)
            ->first();

        if (! $account) {
            return response([
                'message' => 'Account tidak ditemukan atau bukan milik Anda'
            ], 403);
        }

        if ($request->category_id && ! Category::where('id', $request->category_id)
            ->where('user_id', $userId)
            ->exists()) {
            return response([
                'message' => 'Category tidak ditemukan atau bukan milik Anda'
            ], 403);
        }

        $data = \App\Models\RecurringTransaction::create([
            'user_id' => $userId,
            'account_id' => $request->account_id,
            'category_id' => $request->category_id,
            'type' => $request->type,
            'amount' => $request->amount,
            'day' => $request->day,
            'note' => $request->note,
            'is_active' => true,
        ]);

        $data->load(['account', 'category']);

        return response([
            'message' => 'Transaksi rutin berhasil dibuat',
            'data' => $data
        ], 201);
    }

    // 🔍 DETAIL
    public function show(Request $request, $id)
    {
        $data = ModelsRecurringTransaction::with(['account', 'category'])
            ->where('user_id', $request->user()->id)
            ->where('id', $id)
            ->first();

        if (! $data) {
            return response([
                'message' => 'Data tidak ditemukan'
            ], 404);
        }

        return response([
            'data' => $data
        ], 200);
    }

    // ✏️ UPDATE
    public function update(Request $request, $id)
    {
        $userId = $request->user()->id;

        $data = \App\Models\RecurringTransaction::where('user_id', $userId)
            ->where('id', $id)
            ->first();

        if (! $data) {
            return response([
                'message' => 'Data tidak ditemukan'
            ], 404);
        }

        $request->validate([
            'account_id' => 'sometimes|exists:accounts,id',
            'category_id' => 'nullable|exists:categories,id',
            'type' => 'sometimes|in:pemasukan,pengeluaran',
            'amount' => 'sometimes|numeric|min:0',
            'day' => 'sometimes|integer|min:1|max:31',
            'note' => 'nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ]);

        if ($request->has('account_id') && ! Account::where('id', $request->account_id)
            ->where('user_id', $userId)
            ->exists()) {
            return response([
                'message' => 'Account tidak ditemukan atau bukan milik Anda'
            ], 403);
        }

        if ($request->category_id && ! Category::where('id', $request->category_id)
            ->where('user_id', $userId)
            ->exists()) {
            return response([
                'message' => 'Category tidak ditemukan atau bukan milik Anda'
            ], 403);
        }

        $data->update([
            'account_id' => $request->account_id ?? $data->account_id,
            'category_id' => $request->has('category_id') ? $request->category_id : $data->category_id,
            'type' => $request->type ?? $data->type,
            'amount' => $request->amount ?? $data->amount,
            'day' => $request->day ?? $data->day,
            'note' => $request->has('note') ? $request->note : $data->note,
            'is_active' => $request->has('is_active') ? $request->is_active : $data->is_active,
        ]);

        $data->load(['account', 'category']);

        return response([
            'message' => 'Transaksi rutin berhasil diupdate',
            'data' => $data
        ], 200);
    }

    // ❌ DELETE
    public function destroy(Request $request, $id)
    {
        $data = \App\Models\RecurringTransaction::where('user_id', $request->user()->id)
            ->where('id', $id)
            ->first();

        if (! $data) {
            return response([
                'message' => 'Data tidak ditemukan'
            ], 404);
        }

        $data->delete();

        return response([
            'message' => 'Transaksi rutin berhasil dihapus'
        ], 200);
    }

    // 🚀 FALLBACK: dipanggil dari app saat dibuka, jalankan transaksi rutin user ini jika due
    public function runDue(Request $request)
    {
        $created = $this->service->runDueTransactions($request->user()->id);

        return response([
            'message' => count($created) > 0
                ? 'Transaksi rutin berhasil dijalankan'
                : 'Tidak ada transaksi rutin yang due hari ini',
            'data' => $created,
        ], 200);
    }
}
