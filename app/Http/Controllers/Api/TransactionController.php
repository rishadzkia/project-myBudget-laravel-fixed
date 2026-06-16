<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Category;
use App\Models\Transaction;
use App\Services\BudgetService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function __construct(private BudgetService $budgetService) {}

    // 🔍 GET semua transaksi milik user login
    public function index(Request $request)
    {
        $transactions = Transaction::with(['account', 'category', 'bill'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('transaction_time')
            ->orderByDesc('created_at')
            ->get();

        return response([
            'data' => $transactions
        ], 200);
    }

    // ➕ CREATE transaksi
    public function store(Request $request)
    {
        $request->validate([
            'account_id'         => 'required|exists:accounts,id',
            'category_id'        => 'nullable|exists:categories,id',
            'bill_id'            => 'nullable|exists:bills,id',
            'monthly_setting_id' => 'nullable|exists:monthly_settings,id',
            'type'               => 'required|in:pemasukan,pengeluaran',
            'amount'             => 'required|numeric|min:1',
            'transaction_time'   => 'nullable|date',
        ]);

        $userId = $request->user()->id;

        return DB::transaction(function () use ($request, $userId) {
            $account = Account::where('id', $request->account_id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$account) {
                return response([
                    'message' => 'Account tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            if (
                $request->category_id &&
                !Category::where('id', $request->category_id)
                    ->where('user_id', $userId)
                    ->exists()
            ) {
                return response([
                    'message' => 'Category tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            if (
                $request->bill_id &&
                !Bill::where('id', $request->bill_id)
                    ->where('user_id', $userId)
                    ->exists()
            ) {
                return response([
                    'message' => 'Bill tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            $amount = (float) $request->amount;
            $saldoSekarang = (float) $account->saldo;

            // ✅ INI BAGIAN PENTING: CEGAH SALDO MINUS
            if ($request->type === 'pengeluaran' && $amount > $saldoSekarang) {
                return response([
                    'message' => 'Saldo tidak cukup. Saldo kamu hanya ' . $this->formatRupiah($saldoSekarang)
                ], 422);
            }

            $transaction = Transaction::create([
                'user_id'            => $userId,
                'account_id'         => $request->account_id,
                'category_id'        => $request->category_id,
                'bill_id'            => $request->bill_id,
                'monthly_setting_id' => $request->monthly_setting_id,
                'type'               => $request->type,
                'amount'             => $amount,
                'transaction_time'   => $request->transaction_time
                    ? Carbon::parse($request->transaction_time)
                    : now(),
            ]);

            // ✅ Update saldo rekening
            if ($request->type === 'pemasukan') {
                $account->saldo = $saldoSekarang + $amount;
            } else {
                $account->saldo = $saldoSekarang - $amount;
            }

            $account->save();

            // ✅ Potong budget & catat daily log jika pengeluaran + ada kategori + ada monthly_setting
            if (
                $request->type === 'pengeluaran' &&
                $request->category_id &&
                $request->monthly_setting_id
            ) {
                $this->budgetService->processExpense(
                    monthlySettingId: $request->monthly_setting_id,
                    categoryId:       $request->category_id,
                    amount:           $amount,
                );
            }

            return response([
                'message' => 'Transaksi berhasil dibuat',
                'data'    => $transaction->fresh(['account', 'category', 'bill']),
            ], 201);
        });
    }

    // 🔍 DETAIL
    public function show(Request $request, $id)
    {
        $transaction = Transaction::with(['account', 'category', 'bill'])
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (!$transaction) {
            return response([
                'message' => 'Transaksi tidak ditemukan'
            ], 404);
        }

        return response([
            'data' => $transaction
        ], 200);
    }

    // ✏️ UPDATE
    public function update(Request $request, $id)
    {
        $request->validate([
            'account_id'  => 'sometimes|exists:accounts,id',
            'category_id' => 'nullable|exists:categories,id',
            'bill_id'     => 'nullable|exists:bills,id',
            'type'        => 'sometimes|in:pemasukan,pengeluaran',
            'amount'      => 'sometimes|numeric|min:1',
        ]);

        $userId = $request->user()->id;

        return DB::transaction(function () use ($request, $id, $userId) {
            $transaction = Transaction::where('id', $id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                return response([
                    'message' => 'Transaksi tidak ditemukan'
                ], 404);
            }

            $newAccountId = $request->account_id ?? $transaction->account_id;
            $newType = $request->type ?? $transaction->type;
            $newAmount = (float) ($request->amount ?? $transaction->amount);
            $newCategoryId = $request->has('category_id')
                ? $request->category_id
                : $transaction->category_id;
            $newBillId = $request->has('bill_id')
                ? $request->bill_id
                : $transaction->bill_id;

            if (
                $newCategoryId &&
                !Category::where('id', $newCategoryId)
                    ->where('user_id', $userId)
                    ->exists()
            ) {
                return response([
                    'message' => 'Category tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            if (
                $newBillId &&
                !Bill::where('id', $newBillId)
                    ->where('user_id', $userId)
                    ->exists()
            ) {
                return response([
                    'message' => 'Bill tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            $oldAccount = Account::where('id', $transaction->account_id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$oldAccount) {
                return response([
                    'message' => 'Account lama tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            if ($newAccountId == $oldAccount->id) {
                $newAccount = $oldAccount;
            } else {
                $newAccount = Account::where('id', $newAccountId)
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->first();

                if (!$newAccount) {
                    return response([
                        'message' => 'Account baru tidak ditemukan atau bukan milik Anda'
                    ], 403);
                }
            }

            /*
             * Hitung efek saldo tanpa langsung save dulu.
             * Biar kalau hasil akhirnya minus, update ditolak.
             */

            $oldAccountSaldo = (float) $oldAccount->saldo;
            $newAccountSaldo = (float) $newAccount->saldo;

            // 1. Balikin efek transaksi lama
            if ($transaction->type === 'pemasukan') {
                $oldAccountSaldo -= (float) $transaction->amount;
            } else {
                $oldAccountSaldo += (float) $transaction->amount;
            }

            // 2. Terapkan efek transaksi baru
            if ($newAccountId == $oldAccount->id) {
                if ($newType === 'pemasukan') {
                    $oldAccountSaldo += $newAmount;
                } else {
                    $oldAccountSaldo -= $newAmount;
                }

                if ($oldAccountSaldo < 0) {
                    return response([
                        'message' => 'Saldo tidak cukup. Saldo rekening akan menjadi minus jika transaksi ini diupdate.'
                    ], 422);
                }

                $oldAccount->saldo = $oldAccountSaldo;
                $oldAccount->save();
            } else {
                if ($oldAccountSaldo < 0) {
                    return response([
                        'message' => 'Saldo rekening lama tidak cukup untuk rollback transaksi ini.'
                    ], 422);
                }

                if ($newType === 'pemasukan') {
                    $newAccountSaldo += $newAmount;
                } else {
                    $newAccountSaldo -= $newAmount;
                }

                if ($newAccountSaldo < 0) {
                    return response([
                        'message' => 'Saldo ' . $newAccount->account_name . ' tidak cukup. Saldo kamu hanya ' . $this->formatRupiah((float) $newAccount->saldo)
                    ], 422);
                }

                $oldAccount->saldo = $oldAccountSaldo;
                $oldAccount->save();

                $newAccount->saldo = $newAccountSaldo;
                $newAccount->save();
            }

            // ✅ Rollback budget lama sebelum update
            if (
                $transaction->type === 'pengeluaran' &&
                $transaction->category_id &&
                $transaction->monthly_setting_id
            ) {
                $this->budgetService->reverseExpense(
                    monthlySettingId: $transaction->monthly_setting_id,
                    categoryId:       $transaction->category_id,
                    amount:           (float) $transaction->amount,
                );
            }

            $transaction->update([
                'account_id'  => $newAccountId,
                'category_id' => $newCategoryId,
                'bill_id'     => $newBillId,
                'type'        => $newType,
                'amount'      => $newAmount,
            ]);

            // ✅ Apply budget baru setelah update
            if (
                $newType === 'pengeluaran' &&
                $newCategoryId &&
                $transaction->monthly_setting_id
            ) {
                $this->budgetService->processExpense(
                    monthlySettingId: $transaction->monthly_setting_id,
                    categoryId:       $newCategoryId,
                    amount:           $newAmount,
                );
            }

            return response([
                'message' => 'Transaksi berhasil diupdate',
                'data'    => $transaction->fresh(['account', 'category', 'bill']),
            ], 200);
        });
    }

    // ❌ DELETE
    public function destroy(Request $request, $id)
    {
        $userId = $request->user()->id;

        return DB::transaction(function () use ($id, $userId) {
            $transaction = Transaction::where('id', $id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$transaction) {
                return response([
                    'message' => 'Transaksi tidak ditemukan'
                ], 404);
            }

            $account = Account::where('id', $transaction->account_id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$account) {
                return response([
                    'message' => 'Account tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            $saldoSekarang = (float) $account->saldo;
            $amount = (float) $transaction->amount;

            /*
             * Kalau hapus pemasukan, saldo akan dikurangi.
             * Jadi tetap harus dicek biar saldo tidak minus.
             */
            if ($transaction->type === 'pemasukan') {
                if ($amount > $saldoSekarang) {
                    return response([
                        'message' => 'Transaksi pemasukan ini tidak bisa dihapus karena saldo rekening tidak cukup. Saldo kamu hanya ' . $this->formatRupiah($saldoSekarang)
                    ], 422);
                }

                $account->saldo = $saldoSekarang - $amount;
            } else {
                $account->saldo = $saldoSekarang + $amount;
            }

            $account->save();

            // ✅ Rollback budget jika pengeluaran
            if (
                $transaction->type === 'pengeluaran' &&
                $transaction->category_id &&
                $transaction->monthly_setting_id
            ) {
                $this->budgetService->reverseExpense(
                    monthlySettingId: $transaction->monthly_setting_id,
                    categoryId:       $transaction->category_id,
                    amount:           $amount,
                );
            }

            $transaction->delete();

            return response([
                'message' => 'Transaksi berhasil dihapus'
            ], 200);
        });
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}