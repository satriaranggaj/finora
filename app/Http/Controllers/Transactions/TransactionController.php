<?php

namespace App\Http\Controllers\Transactions;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class TransactionController extends Controller
{
    public function __construct()
    {
        // Auth middleware already applied at route group level
    }

    /**
     * Daftar transaksi pengguna (dengan filter opsional).
     */
    public function index(): JsonResponse
    {
        $userId = auth()->id();
        $type = request('type');
        $start = request('start_date');
        $end = request('end_date');

        $query = Transaction::forUser($userId)
            ->with(['moneyLocation', 'destinationMoneyLocation', 'category']);

        if ($type) {
            $query->type($type);
        }
        if ($start && $end) {
            $query->betweenDates($start, $end);
        }

        $transactions = $query->orderBy('transaction_date', 'desc')
            ->paginate(15);

        return response()->json($transactions);
    }

    /**
     * Simpan transaksi baru.
     */
    public function store(StoreTransactionRequest $request, CreateTransaction $createTransaction): JsonResponse
    {
        $transaction = $createTransaction->execute($request->validated());

        $this->invalidateDashboardCache();

        return response()->json([
            'message' => 'Transaksi berhasil disimpan.',
            'transaction' => $transaction,
        ], 201);
    }

    /**
     * Perbarui transaksi.
     */
    public function update(UpdateTransactionRequest $request, Transaction $transaction, UpdateTransaction $updateTransaction): JsonResponse
    {
        if ($transaction->user_id !== auth()->id()) {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        $transaction = $updateTransaction->execute($transaction, $request->validated());

        $this->invalidateDashboardCache();

        return response()->json([
            'message' => 'Transaksi berhasil diperbarui.',
            'transaction' => $transaction,
        ]);
    }

    /**
     * Hapus transaksi.
     */
    public function destroy(Transaction $transaction, DeleteTransaction $deleteTransaction): JsonResponse
    {
        if ($transaction->user_id !== auth()->id()) {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        $deleteTransaction->execute($transaction);

        $this->invalidateDashboardCache();

        return response()->json(['message' => 'Transaksi berhasil dihapus.']);
    }

    /**
     * Hapus cache dashboard untuk user yang sedang login.
     */
    protected function invalidateDashboardCache(): void
    {
        $userId = auth()->id();
        Cache::forget("finora.dashboard_summary.{$userId}");
    }
}
