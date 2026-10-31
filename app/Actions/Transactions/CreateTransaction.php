<?php

namespace App\Actions\Transactions;

use App\Models\Category;
use App\Models\MoneyLocation;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateTransaction
{
    /**
     * Buat transaksi baru (income / expense / transfer) secara atomic dan concurrency-safe.
     *
     * Semua validasi kepemilikan dan saldo dilakukan di dalam DB::transaction()
     * dengan lockForUpdate() pada Money Location yang terkait.
     *
     * @param  array{
     *     user_id: int,
     *     type: 'income'|'expense'|'transfer',
     *     amount: int,
     *     money_location_id: int,
     *     destination_money_location_id?: int|null,
     *     category_id?: int|null,
     *     transaction_date: string,
     *     description?: string|null,
     * }  $data
     * @return Transaction
     * @throws ValidationException
     */
    public function execute(array $data): Transaction
    {
        $userId = $data['user_id'] ?? auth()->id();
        $type = $data['type'];
        $amount = (int) $data['amount'];
        $moneyLocationId = $data['money_location_id'];
        $destinationId = $data['destination_money_location_id'] ?? null;
        $categoryId = $data['category_id'] ?? null;
        $transactionDate = $data['transaction_date'];
        $description = $data['description'] ?? null;

        // Validasi nominal
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal harus lebih besar dari nol.',
            ]);
        }

        return DB::transaction(function () use (
            $userId,
            $type,
            $amount,
            $moneyLocationId,
            $destinationId,
            $categoryId,
            $transactionDate,
            $description
        ) {
            // ---------- Validasi kepemilikan Money Location sumber ----------
            $source = MoneyLocation::forUser($userId)
                ->where('id', $moneyLocationId)
                ->lockForUpdate()
                ->first();

            if (! $source) {
                throw ValidationException::withMessages([
                    'money_location_id' => 'Money location sumber tidak valid atau tidak dimiliki oleh Anda.',
                ]);
            }

            // ---------- Validasi untuk transfer ----------
            if ($type === 'transfer') {
                if (! $destinationId) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Tujuan transfer wajib diisi.',
                    ]);
                }

                if ($moneyLocationId == $destinationId) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Tujuan transfer harus berbeda dengan sumber.',
                    ]);
                }

                // Lock destinasi dengan urutan konsisten (ID terkecil dulu) untuk mencegah deadlock
                $lockIds = [$moneyLocationId, $destinationId];
                sort($lockIds);

                MoneyLocation::forUser($userId)
                    ->whereIn('id', $lockIds)
                    ->lockForUpdate()
                    ->get();

                $destination = MoneyLocation::forUser($userId)
                    ->where('id', $destinationId)
                    ->first();

                if (! $destination) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Money location tujuan tidak valid atau tidak dimiliki oleh Anda.',
                    ]);
                }

                // Validasi saldo sumber mencukupi
                if ($source->currentBalance() - $amount < 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Saldo sumber tidak mencukupi untuk transfer.',
                    ]);
                }
            } else {
                // Untuk income/expense, pastikan money location dimiliki pengguna
                if (! $source) {
                    throw ValidationException::withMessages([
                        'money_location_id' => 'Money location tidak valid atau tidak dimiliki oleh Anda.',
                    ]);
                }

                // Validasi kategori untuk income/expense
                if ($categoryId) {
                    $category = Category::forUser($userId)
                        ->where('id', $categoryId)
                        ->where('type', $type)
                        ->first();

                    if (! $category) {
                        throw ValidationException::withMessages([
                            'category_id' => 'Kategori tidak valid untuk jenis transaksi ini.',
                        ]);
                    }
                }
            }

            // ---------- Buat transaksi ----------
            $transaction = Transaction::create([
                'user_id' => $userId,
                'type' => $type,
                'amount' => $amount,
                'money_location_id' => $moneyLocationId,
                'destination_money_location_id' => $destinationId,
                'category_id' => $categoryId,
                'transaction_date' => $transactionDate,
                'description' => $description,
            ]);

            return $transaction->load(['moneyLocation', 'destinationMoneyLocation', 'category']);
        });
    }
}
