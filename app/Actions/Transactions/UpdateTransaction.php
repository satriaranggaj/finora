<?php

namespace App\Actions\Transactions;

use App\Models\Category;
use App\Models\MoneyLocation;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateTransaction
{
    /**
     * Perbarui transaksi secara atomic dan concurrency-safe.
     *
     * Saldo money location dihitung secara dinamis dari agregasi transaksi
     * (tidak disimpan sebagai running balance di initial_balance).
     *
     * @param  Transaction  $transaction
     * @param  array{
     *     type?: 'income'|'expense'|'transfer',
     *     amount?: int,
     *     money_location_id?: int,
     *     destination_money_location_id?: int|null,
     *     category_id?: int|null,
     *     transaction_date?: string,
     *     description?: string|null,
     * }  $data
     * @return Transaction
     * @throws ValidationException
     */
    public function execute(Transaction $transaction, array $data): Transaction
    {
        $userId = auth()->id();

        if ($transaction->user_id !== $userId) {
            abort(403);
        }

        $newType = $data['type'] ?? $transaction->type;
        $newAmount = (int) ($data['amount'] ?? $transaction->amount);
        $newMoneyLocationId = $data['money_location_id'] ?? $transaction->money_location_id;
        $newDestinationId = $data['destination_money_location_id'] ?? $transaction->destination_money_location_id;
        $newCategoryId = $data['category_id'] ?? $transaction->category_id;
        $newTransactionDate = $data['transaction_date'] ?? $transaction->transaction_date;
        $newDescription = $data['description'] ?? $transaction->description;

        // Validasi nominal
        if ($newAmount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal harus lebih besar dari nol.',
            ]);
        }

        return DB::transaction(function () use (
            $transaction,
            $userId,
            $newType,
            $newAmount,
            $newMoneyLocationId,
            $newDestinationId,
            $newCategoryId,
            $newTransactionDate,
            $newDescription
        ) {
            // ---------- Validasi kepemilikan Money Location sumber ----------
            $source = MoneyLocation::forUser($userId)
                ->where('id', $newMoneyLocationId)
                ->lockForUpdate()
                ->first();

            if (! $source) {
                throw ValidationException::withMessages([
                    'money_location_id' => 'Money location tidak valid atau tidak dimiliki oleh Anda.',
                ]);
            }

            // ---------- Validasi untuk transfer ----------
            if ($newType === 'transfer') {
                if (! $newDestinationId) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Tujuan transfer wajib diisi.',
                    ]);
                }

                if ($newMoneyLocationId == $newDestinationId) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Tujuan transfer harus berbeda dengan sumber.',
                    ]);
                }

                // Lock destinasi dengan urutan konsisten (ID terkecil dulu) untuk mencegah deadlock
                $lockIds = [$newMoneyLocationId, $newDestinationId];
                sort($lockIds);

                MoneyLocation::forUser($userId)
                    ->whereIn('id', $lockIds)
                    ->lockForUpdate()
                    ->get();

                $destination = MoneyLocation::forUser($userId)
                    ->where('id', $newDestinationId)
                    ->first();

                if (! $destination) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Money location tujuan tidak valid atau tidak dimiliki oleh Anda.',
                    ]);
                }

                // Validasi saldo sumber mencukupi (gunakan saldo saat ini tanpa transaksi ini)
                $currentBalance = $source->currentBalance();
                $currentTransactionAmount = (int) $transaction->amount;
                $isSourceTransferOut = $transaction->type === 'transfer' && $transaction->money_location_id === $source->id;

                // Jika transaksi lama adalah transfer keluar dari sumber ini, tambahkan kembali
                // saldo yang akan dikurangi untuk hitung saldo yang tersedia sebenarnya
                $availableBalance = $isSourceTransferOut
                    ? $currentBalance + $currentTransactionAmount
                    : $currentBalance;

                if ($availableBalance - $newAmount < 0) {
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
                if ($newCategoryId) {
                    $category = Category::forUser($userId)
                        ->where('id', $newCategoryId)
                        ->where('type', $newType)
                        ->first();

                    if (! $category) {
                        throw ValidationException::withMessages([
                            'category_id' => 'Kategori tidak valid untuk jenis transaksi ini.',
                        ]);
                    }
                }
            }

            // ---------- Perbarui transaksi ----------
            $transaction->update([
                'type' => $newType,
                'amount' => $newAmount,
                'money_location_id' => $newMoneyLocationId,
                'destination_money_location_id' => $newDestinationId,
                'category_id' => $newCategoryId,
                'transaction_date' => $newTransactionDate,
                'description' => $newDescription,
            ]);

            return $transaction->fresh(['moneyLocation', 'destinationMoneyLocation', 'category']);
        });
    }
}
