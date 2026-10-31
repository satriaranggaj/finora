<?php

namespace App\Actions\Transactions;

use App\Models\MoneyLocation;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateTransaction
{
    /**
     * Perbarui transaksi secara atomic.
     *
     * Saldo money location dihitung secara dinamis dari agregasi transaksi
     * (tidak disimpan sebagai running balance di initial_balance).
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

        // Validasi transfer
        if ($newType === 'transfer') {
            if (! $newDestinationId || $newMoneyLocationId == $newDestinationId) {
                throw ValidationException::withMessages([
                    'destination_money_location_id' => 'Tujuan transfer harus berbeda dengan sumber.',
                ]);
            }

            $source = MoneyLocation::find($newMoneyLocationId);
            if (! $source || $source->user_id !== $userId) {
                throw ValidationException::withMessages([
                    'money_location_id' => 'Money location sumber tidak valid.',
                ]);
            }
        }

        return DB::transaction(function () use ($transaction, $newType, $newAmount, $newMoneyLocationId, $newDestinationId, $data) {
            $transaction->update(array_merge($data, [
                'type' => $newType,
                'amount' => $newAmount,
                'money_location_id' => $newMoneyLocationId,
                'destination_money_location_id' => $newDestinationId,
            ]));

            return $transaction->fresh(['moneyLocation', 'destinationMoneyLocation', 'category']);
        });
    }
}
