<?php

namespace App\Actions\Transactions;

use App\Models\MoneyLocation;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateTransaction
{
    /**
     * Buat transaksi baru (income / expense / transfer) secara atomic.
     */
    public function execute(array $data): Transaction
    {
        $userId = $data['user_id'] ?? auth()->id();
        $type = $data['type'];
        $amount = (int) $data['amount'];
        $moneyLocationId = $data['money_location_id'];
        $destinationId = $data['destination_money_location_id'] ?? null;

        // Validasi bisnis transfer
        if ($type === 'transfer') {
            if (! $destinationId || $moneyLocationId == $destinationId) {
                throw ValidationException::withMessages([
                    'destination_money_location_id' => 'Tujuan transfer harus berbeda dengan sumber.',
                ]);
            }

            $source = MoneyLocation::find($moneyLocationId);
            if (! $source || $source->user_id !== $userId) {
                throw ValidationException::withMessages([
                    'money_location_id' => 'Money location sumber tidak valid.',
                ]);
            }

            if ($source->currentBalance() - $amount < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Saldo sumber tidak mencukupi untuk transfer.',
                ]);
            }
        }

        return DB::transaction(function () use ($userId, $type, $amount, $moneyLocationId, $destinationId, $data) {
            $transaction = Transaction::create(array_merge($data, [
                'user_id' => $userId,
                'type' => $type,
                'amount' => $amount,
                'money_location_id' => $moneyLocationId,
                'destination_money_location_id' => $destinationId,
            ]));

            return $transaction->load(['moneyLocation', 'destinationMoneyLocation', 'category']);
        });
    }
}
