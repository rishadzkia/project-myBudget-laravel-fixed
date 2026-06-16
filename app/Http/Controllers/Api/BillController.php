<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Bill;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillController extends Controller
{
    // GET semua bills milik user login + status otomatis
    public function index(Request $request)
    {
        $today = $this->today();

        $bills = Bill::where('user_id', $request->user()->id)
            ->get()
            ->map(fn ($bill) => $this->withComputedStatus($bill, $today))
            ->sortBy(function ($bill) {
                if ($bill['status'] === 'terlambat') {
                    return '0-' . $bill['due_date'];
                }

                if ($bill['status'] === 'akan_datang') {
                    return '1-' . $bill['due_date'];
                }

                return '2-' . $bill['due_date'];
            })
            ->values();

        return response([
            'data' => $bills
        ], 200);
    }

    // POST tambah bill
    public function store(Request $request)
    {
        $request->validate([
            'bill_name' => 'required|string|max:100',
            'amount' => 'required|numeric|min:1',
            'due_day' => 'required|integer|min:1|max:31',
        ]);

        $bill = Bill::create([
            'user_id' => $request->user()->id,
            'bill_name' => $request->bill_name,
            'amount' => $request->amount,
            'due_day' => $request->due_day,
            'last_paid_year' => null,
            'last_paid_month' => null,
        ]);

        return response([
            'message' => 'Bill berhasil dibuat',
            'data' => $this->withComputedStatus($bill->fresh(), $this->today()),
        ], 201);
    }

    // GET detail bill
    public function show(Request $request, int $id)
    {
        $bill = Bill::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $bill) {
            return response([
                'message' => 'Bill tidak ditemukan'
            ], 404);
        }

        return response([
            'data' => $this->withComputedStatus($bill, $this->today())
        ], 200);
    }

    // PUT update bill
    public function update(Request $request, int $id)
    {
        $bill = Bill::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $bill) {
            return response([
                'message' => 'Bill tidak ditemukan'
            ], 404);
        }

        $request->validate([
            'bill_name' => 'sometimes|string|max:100',
            'amount' => 'sometimes|numeric|min:1',
            'due_day' => 'sometimes|integer|min:1|max:31',
        ]);

        $bill->update([
            'bill_name' => $request->bill_name ?? $bill->bill_name,
            'amount' => $request->amount ?? $bill->amount,
            'due_day' => $request->due_day ?? $bill->due_day,
        ]);

        return response([
            'message' => 'Bill berhasil diupdate',
            'data' => $this->withComputedStatus($bill->fresh(), $this->today())
        ], 200);
    }

    // POST /api-bills/{id}/pay
    // Bayar tagihan: potong saldo rekening, buat transaksi, pindah status ke selesai bulan ini
    public function pay(Request $request, int $id)
    {
        $request->validate([
            'account_id' => 'required|exists:accounts,id',
            'amount' => 'nullable|numeric|min:1',
            'paid_at' => 'nullable|date',
        ]);

        $userId = $request->user()->id;

        return DB::transaction(function () use ($request, $id, $userId) {
            $bill = Bill::where('id', $id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (! $bill) {
                return response([
                    'message' => 'Bill tidak ditemukan'
                ], 404);
            }

            $account = Account::where('id', $request->account_id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (! $account) {
                return response([
                    'message' => 'Rekening tidak ditemukan atau bukan milik Anda'
                ], 403);
            }

            $amount = (float) ($request->amount ?? $bill->amount);
            $saldoSekarang = (float) $account->saldo;

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => ['Nominal pembayaran harus lebih dari Rp 0']
                ]);
            }

            if ($amount > $saldoSekarang) {
                return response([
                    'message' => 'Saldo tidak cukup. Saldo kamu hanya ' . $this->formatRupiah($saldoSekarang)
                ], 422);
            }

            $paidAt = $request->paid_at
                ? Carbon::parse($request->paid_at)->timezone(config('app.timezone', 'Asia/Jakarta'))
                : $this->today();

            $transaction = Transaction::create([
                'user_id' => $userId,
                'account_id' => $account->id,
                'category_id' => null,
                'bill_id' => $bill->id,
                'monthly_setting_id' => null,
                'type' => 'pengeluaran',
                'amount' => $amount,
                'transaction_time' => $paidAt,
            ]);

            $account->saldo = $saldoSekarang - $amount;
            $account->save();

            $bill->update([
                'last_paid_year' => (int) $paidAt->year,
                'last_paid_month' => (int) $paidAt->month,
            ]);

            return response([
                'message' => 'Tagihan berhasil dibayar',
                'data' => $this->withComputedStatus($bill->fresh(), $this->today()),
                'transaction' => $transaction->fresh(['account', 'bill']),
            ], 200);
        });
    }

    // DELETE bill
    public function destroy(Request $request, int $id)
    {
        $bill = Bill::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $bill) {
            return response([
                'message' => 'Bill tidak ditemukan'
            ], 404);
        }

        $bill->delete();

        return response([
            'message' => 'Bill berhasil dihapus'
        ], 200);
    }

    private function today(): Carbon
    {
        return Carbon::now(config('app.timezone', 'Asia/Jakarta'))->startOfDay();
    }

    private function withComputedStatus(Bill $bill, Carbon $today): array
    {
        $year = (int) $today->year;
        $month = (int) $today->month;

        $daysInMonth = $today->copy()->daysInMonth;
        $safeDueDay = min((int) $bill->due_day, $daysInMonth);

        $dueDate = Carbon::create(
            $year,
            $month,
            $safeDueDay,
            0,
            0,
            0,
            config('app.timezone', 'Asia/Jakarta')
        )->startOfDay();

        $isPaidThisMonth =
            (int) $bill->last_paid_year === $year &&
            (int) $bill->last_paid_month === $month;

        if ($isPaidThisMonth) {
            $status = 'selesai';
            $statusLabel = 'Selesai';
            $daysLeft = 0;
        } else {
            $daysLeft = $today->diffInDays($dueDate, false);

            if ($daysLeft < 0) {
                $status = 'terlambat';
                $statusLabel = 'Terlambat';
            } elseif ($daysLeft === 0) {
                $status = 'akan_datang';
                $statusLabel = 'Hari ini';
            } elseif ($daysLeft === 1) {
                $status = 'akan_datang';
                $statusLabel = 'Besok';
            } elseif ($daysLeft <= 7) {
                $status = 'akan_datang';
                $statusLabel = $daysLeft . ' hari lagi';
            } else {
                $status = 'akan_datang';
                $statusLabel = 'Akan datang';
            }
        }

        return [
            'id' => $bill->id,
            'user_id' => $bill->user_id,
            'bill_name' => $bill->bill_name,
            'amount' => (float) $bill->amount,
            'due_day' => (int) $bill->due_day,
            'due_date' => $dueDate->toDateString(),
            'days_left' => (int) $daysLeft,
            'status' => $status,
            'status_label' => $statusLabel,
            'last_paid_year' => $bill->last_paid_year,
            'last_paid_month' => $bill->last_paid_month,
            'created_at' => optional($bill->created_at)->toISOString(),
            'updated_at' => optional($bill->updated_at)->toISOString(),
        ];
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
