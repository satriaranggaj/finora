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
     * Saat update, dampak transaksi lama dibalik terlebih dahulu, kemudian
     * dampak transaksi baru diterapkan. Semua Money Location yang terdampak
     * (lama dan baru) di-lock berdasarkan urutan ID untuk mencegah deadlock.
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

        // Untuk transfer, validasi sumber dan tujuan berbeda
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
            // ---------- Kumpulkan semua Money Location yang akan di-lock ----------
            $lockIds = [$newMoneyLocationId];
            if ($newType === 'transfer' && $newDestinationId) {
                $lockIds[] = $newDestinationId;
            }

            // Jika transaksi lama adalah transfer dan lokasi lama berbeda dari baru,
            // sertakan juga lokasi lama dalam lock
            if ($transaction->type === 'transfer') {
                if ($transaction->money_location_id && ! in_array($transaction->money_location_id, $lockIds)) {
                    $lockIds[] = $transaction->money_location_id;
                }
                if ($transaction->destination_money_location_id && ! in_array($transaction->destination_money_location_id, $lockIds)) {
                    $lockIds[] = $transaction->destination_money_location_id;
                }
            } elseif ($transaction->money_location_id && ! in_array($transaction->money_location_id, $lockIds)) {
                $lockIds[] = $transaction->money_location_id;
            }

            // Urutkan ID secara deterministik untuk mencegah deadlock
            sort($lockIds);

            // ---------- Lock semua Money Location secara bersamaan ----------
            $lockedLocations = MoneyLocation::forUser($userId)
                ->whereIn('id', $lockIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // ---------- Validasi kepemilikan Money Location sumber baru ----------
            $newSource = $lockedLocations->get($newMoneyLocationId);

            if (! $newSource) {
                throw ValidationException::withMessages([
                    'money_location_id' => 'Money location tidak valid atau tidak dimiliki oleh Anda.',
                ]);
            }

            // ---------- Validasi untuk transfer ----------
            if ($newType === 'transfer') {
                $newDestination = $lockedLocations->get($newDestinationId);

                if (! $newDestination) {
                    throw ValidationException::withMessages([
                        'destination_money_location_id' => 'Money location tujuan tidak valid atau tidak dimiliki oleh Anda.',
                    ]);
                }
            }

            // ---------- Hitung saldo proyeksi untuk semua Money Location yang terdampak ----------
            // Saldo awal: current balance tanpa transaksi lama
            // Kemudian terapkan dampak transaksi baru
            $projectedBalances = [];

            foreach ($lockedLocations as $location) {
                $balance = $location->currentBalance($transaction->id);

                // Terapkan dampak transaksi baru pada lokasi ini
                if ($newType === 'income' && $location->id === $newMoneyLocationId) {
                    $balance += $newAmount;
                } elseif ($newType === 'expense' && $location->id === $newMoneyLocationId) {
                    $balance -= $newAmount;
                } elseif ($newType === 'transfer') {
                    if ($location->id === $newMoneyLocationId) {
                        // Sumber transfer: saldo berkurang
                        $balance -= $newAmount;
                    } elseif ($location->id === $newDestinationId) {
                        // Tujuan transfer: saldo bertambah
                        $balance += $newAmount;
                    }
                }

                $projectedBalances[$location->id] = $balance;

                // Validasi saldo tidak negatif
                if ($balance < 0) {
                    if ($newType === 'expense' && $location->id === $newMoneyLocationId) {
                        throw ValidationException::withMessages([
                            'amount' => 'Saldo tidak mencukupi untuk pengeluaran.',
                        ]);
                    } elseif ($newType === 'transfer' && $location->id === $newMoneyLocationId) {
                        throw ValidationException::withMessages([
                            'amount' => 'Saldo sumber tidak mencukupi untuk transfer.',
                        ]);
                    } else {
                        throw ValidationException::withMessages([
                            'amount' => 'Saldo tidak mencukupi untuk transaksi ini.',
                        ]);
                    }
                }
            }

            // ---------- Validasi kategori untuk income/expense ----------
            if ($newType !== 'transfer' && $newCategoryId) {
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
