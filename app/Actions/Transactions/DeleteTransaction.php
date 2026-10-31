<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class DeleteTransaction
{
    /**
     * Hapus transaksi secara atomic.
     *
     * Saldo money location dihitung secara dinamis dari agregasi transaksi,
     * sehingga tidak perlu mengubah initial_balance saat menghapus.
     */
    public function execute(Transaction $transaction): void
    {
        $userId = auth()->id();

        if ($transaction->user_id !== $userId) {
            abort(403);
        }

        DB::transaction(function () use ($transaction) {
            $transaction->delete();
        });
    }
}
