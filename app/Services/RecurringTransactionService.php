<?php
// app/Services/RecurringTransactionService.php

namespace App\Services;

use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RecurringTransactionService
{
    /**
     * Jalankan semua recurring transaction milik user (atau semua user jika $userId null)
     * yang jatuh pada tanggal hari ini dan belum dijalankan bulan ini.
     *
     * @return array daftar transaksi yang baru dibuat
     */
    public function runDueTransactions(?int $userId = null): array
    {
        $today = Carbon::now();
        $currentDay = $today->day;
        $currentMonth = $today->month;
        $currentYear = $today->year;
        $lastDayOfMonth = $today->copy()->endOfMonth()->day;

        $query = RecurringTransaction::where('is_active', true)
            ->where(function ($q) use ($currentDay, $lastDayOfMonth) {
                // Cocok kalau day == hari ini,
                // atau day > jumlah hari di bulan ini & hari ini adalah hari terakhir bulan
                $q->where('day', $currentDay)
                    ->orWhere(function ($q2) use ($currentDay, $lastDayOfMonth) {
                        $q2->where('day', '>', $lastDayOfMonth)
                            ->where($lastDayOfMonth, '=', $currentDay);
                    });
            })
            ->where(function ($q) use ($currentMonth, $currentYear) {
                $q->whereNull('last_run_month')
                    ->orWhereNull('last_run_year')
                    ->orWhere('last_run_month', '!=', $currentMonth)
                    ->orWhere('last_run_year', '!=', $currentYear);
            });

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $dueItems = $query->get();
        $createdTransactions = [];

        foreach ($dueItems as $item) {
            DB::transaction(function () use ($item, $currentMonth, $currentYear, &$createdTransactions) {
                $account = Account::where('id', $item->account_id)->lockForUpdate()->first();

                if (! $account) {
                    return;
                }

                $transaction = Transaction::create([
                    'user_id' => $item->user_id,
                    'account_id' => $item->account_id,
                    'category_id' => $item->category_id,
                    'bill_id' => null,
                    'monthly_setting_id' => null,
                    'type' => $item->type,
                    'amount' => $item->amount,
                    'transaction_time' => now(),
                    'note' => $item->note,
                ]);

                if ($item->type === 'pemasukan') {
                    $account->saldo += $item->amount;
                } else {
                    $account->saldo -= $item->amount;
                }
                $account->save();

                $item->update([
                    'last_run_month' => $currentMonth,
                    'last_run_year' => $currentYear,
                ]);

                $createdTransactions[] = $transaction;
            });
        }

        return $createdTransactions;
    }
}